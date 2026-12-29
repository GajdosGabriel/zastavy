<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Services\Account\AccountMailing;
use App\Support\AddressFormatter;
use App\Traits\HasModelStatus;
use App\Traits\HasNotices;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class Order extends Model
{
    use HasFactory, HasModelStatus, HasNotices, Notifiable, SoftDeletes;

    protected $guarded = [];

    protected $appends = ['productOrderSum'];

    protected $casts = [
        'billing_snapshot' => 'array',
        'price_adjustment' => 'array',
        'status' => OrderStatus::class,
        'delivery_token_expires_at' => 'datetime',
        'delivery_changed_at' => 'datetime',
    ];

    /** Dokedy platí odkaz „zmeniť adresu doručenia" z potvrdzovacieho e-mailu. */
    public const DELIVERY_TOKEN_DAYS = 60;

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $order->billing_snapshot ??= $order->billingSnapshot();
            $order->snapshot_source ??= 'captured';
            $order->shipping_method_name ??= $order->shippingMethod?->name;
            $order->payment_method_name ??= $order->paymentMethod?->name;
            if (! $order->uuid) {
                $order->uuid = (string) Str::uuid();
            }

            if (! $order->delivery_token) {
                $order->delivery_token = Str::random(64);
                $order->delivery_token_expires_at = now()->addDays(self::DELIVERY_TOKEN_DAYS);
            }
        });

        // Štítok „objednal“ v adresári Accountu závisí od objednávok zákazníka.
        static::saved(function (Order $order) {
            if ($order->wasRecentlyCreated || $order->wasChanged(['status', 'customer_id'])) {
                $mailing = app(AccountMailing::class);
                $mailing->syncContact(Customer::withTrashed()->find($order->customer_id)?->email);

                if ($order->wasChanged('customer_id') && $order->getOriginal('customer_id')) {
                    $mailing->syncContact(Customer::withTrashed()->find($order->getOriginal('customer_id'))?->email);
                }
            }
        });
    }

    public function billingSnapshot(): array
    {
        if ($this->billing_snapshot !== null) return $this->billing_snapshot;
        $customer = $this->customer;
        return [
            'name' => $this->name ?: $customer?->name,
            'company' => $customer?->company,
            'email' => $this->email ?: $customer?->email,
            'phone' => $this->phone ?: $customer?->phone,
            'street' => $customer?->street,
            'postcode' => $customer?->postcode,
            'city' => $customer?->city,
            'country' => 'SK',
            'ico' => $customer?->ico,
            'dic' => $customer?->dic,
            'ic_dic' => $customer?->ic_dic,
        ];
    }

    public function getShippingLabelAttribute(): ?string
    {
        return $this->shipping_method_name ?? $this->shippingMethod?->name;
    }

    public function getPaymentLabelAttribute(): ?string
    {
        return $this->payment_method_name ?? $this->paymentMethod?->name;
    }

    public function getBillingAttribute(): object
    {
        return (object) $this->billingSnapshot();
    }

    public function routeNotificationForMail($notification = null): ?string
    {
        return $this->billingSnapshot()['email'] ?? null;
    }

    public function notifyCustomer(\Illuminate\Notifications\Notification $notification): void
    {
        if (! $this->routeNotificationForMail()) return;

        // Cez Account: odpoveď zákazníka sa vráti do konverzácie objednávky
        // a obsluha ju vidí v spoločnom Inboxe (config/account.php).
        if (app(\App\Services\Account\AccountClient::class)->messagingEnabled()) {
            \App\Jobs\SendOrderMailViaAccount::dispatch($this, $notification)->afterCommit();
            return;
        }

        if (method_exists($notification, 'afterCommit')) $notification->afterCommit();
        $this->notify($notification);
    }

    /** E-maily zákazníkovi k objednávke (história v detaile). */
    public function emails()
    {
        return $this->hasMany(OrderEmail::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** Kupón vydaný zákazníkovi za túto objednávku („Získaj kupón“). */
    public function issuedCoupon()
    {
        return $this->hasOne(Coupon::class, 'source_order_id')->withTrashed();
    }

    /**
     * Riadok z adresára zákazníka, z ktorého adresa prišla.
     *
     * Len stopa pôvodu — čo sa naozaj doručuje, hovorí odtlačok v `delivery_*`.
     */
    public function customerAddress()
    {
        return $this->belongsTo(CustomerAddress::class);
    }

    public function shippingMethod()
    {
        return $this->belongsTo(ShippingMethod::class);
    }

    public function paymentMethod()
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function coupon()
    {
        return $this->belongsTo(Coupon::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function shippings()
    {
        return $this->hasMany(Shipping::class);
    }

    /** Existuje rozpracovaný dodací list (pripravený, ešte neodoslaný)? */
    public function hasPendingShipping(): bool
    {
        return $this->relationLoaded('shippings')
            ? $this->shippings->contains(fn ($shipping) => $shipping->dispatched_at === null)
            : $this->shippings()->whereNull('dispatched_at')->exists();
    }

    public function orderProducts()
    {
        return $this->hasMany(OrderProduct::class);
    }

    public function stocks()
    {
        return $this->hasMany(Stock::class);
    }

    public function orderReturns()
    {
        return $this->hasMany(OrderReturn::class);
    }

    public function mark()
    {
        return $this->morphOne(Mark::class, 'fileable');
    }

    /** Podklady nahrané zákazníkom v košíku (logá, návrhy, objednávkové súbory). */
    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function production()
    {
        return $this->hasOne(OrderProduction::class);
    }

    /** Konverzácia so zákazníkom vrátane udalostí grafiky. */
    public function messages()
    {
        return $this->hasMany(OrderMessage::class);
    }

    /**
     * Súkromný odkaz, cez ktorý zákazník píše k objednávke a schvaľuje grafiku.
     *
     * Token vzniká až pri prvom použití, takže odkaz funguje aj pre staršie
     * objednávky; záznam bez plánu sa v pláne výroby nezobrazuje.
     */
    public function messagesUrl(): string
    {
        $production = OrderProduction::firstOrCreate(['order_id' => $this->id], ['planned' => false]);

        return $production->setRelation('order', $this)->shareUrl();
    }

    /**
     * Má objednávka vlastnú doručovaciu adresu, inú než sídlo zákazníka?
     *
     * Prázdna ulica znamená „doručiť na fakturačnú adresu" — tak vyzerajú
     * všetky objednávky spred tejto funkcie a väčšina objednávok vôbec.
     */
    public function hasCustomDelivery(): bool
    {
        return filled($this->delivery_street) && filled($this->delivery_city);
    }

    /**
     * Adresa, na ktorú sa balík posiela — vlastná, inak fakturačná.
     *
     * Vracia vždy plný tvar, aby volajúci (e-mail, dodací list, verejný detail)
     * nemusel riešiť, odkiaľ ktorý riadok pochádza.
     */
    public function deliverySnapshot(): array
    {
        $customer = $this->billing;

        if (! $this->hasCustomDelivery()) {
            return [
                'is_custom' => false,
                'company'   => $customer?->company,
                'name'      => $this->name ?: $customer?->name,
                'street'    => $customer?->street,
                'postcode'  => AddressFormatter::formatPostcode($customer?->postcode),
                'city'      => $customer?->city,
                'country'   => 'SK',
                'phone'     => $this->phone ?: $customer?->phone,
                'note'      => null,
            ];
        }

        return [
            'is_custom' => true,
            'company'   => $this->delivery_company ?: $customer?->company,
            'name'      => $this->delivery_name,
            'street'    => $this->delivery_street,
            'postcode'  => AddressFormatter::formatPostcode($this->delivery_postcode),
            'city'      => $this->delivery_city,
            'country'   => $this->delivery_country ?: 'SK',
            'phone'     => $this->delivery_phone,
            'note'      => $this->delivery_note,
        ];
    }

    /**
     * Ide balík na fakturačnú adresu? Aj ručne zadaná adresa doručenia môže
     * byť tá istá — vtedy ju v e-maile netreba ukazovať dvakrát.
     */
    public function deliveryMatchesBilling(): bool
    {
        if (! $this->hasCustomDelivery()) {
            return true;
        }

        $customer = $this->billing;
        $norm = fn ($v) => mb_strtolower(preg_replace('/\s+/', '', (string) $v));

        return $customer
            && $norm($this->delivery_street) === $norm($customer->street)
            && $norm($this->delivery_postcode) === $norm($customer->postcode)
            && $norm($this->delivery_city) === $norm($customer->city);
    }

    /**
     * Kým sa adresa smie meniť.
     *
     * Po expedícii je neskoro — balík je na ceste a prepísaná adresa by v
     * systéme klamala o tom, kam sa poslal. Stornovanej a archivovanej
     * objednávky sa to netýka vôbec.
     */
    public function canEditDelivery(): bool
    {
        if ($this->trashed()) {
            return false;
        }

        return in_array(OrderStatus::fromOrder($this), [
            OrderStatus::Draft,
            OrderStatus::Processing,
            OrderStatus::ReadyToShip,
        ], true);
    }

    /** Platí ešte odkaz z e-mailu? Tokenu vyprší platnosť skôr, než sa naň zabudne. */
    public function hasValidDeliveryToken(?string $token): bool
    {
        if (blank($token) || blank($this->delivery_token)) {
            return false;
        }

        if ($this->delivery_token_expires_at && $this->delivery_token_expires_at->isPast()) {
            return false;
        }

        return hash_equals($this->delivery_token, $token);
    }

    /** Verejný detail objednávky — odkaz z e-mailu. */
    public function publicUrl(): string
    {
        return rtrim(config('app.frontend_url'), '/')."/objednavka/{$this->uuid}";
    }

    /** Verejná zmena adresy doručenia — odkaz z e-mailu, chránený tokenom. */
    public function deliveryEditUrl(): ?string
    {
        if (blank($this->delivery_token)) {
            return null;
        }

        return $this->publicUrl().'/adresa?token='.$this->delivery_token;
    }

    public function adjustmentAmount(): float
    {
        return \App\Support\OrderPricing::amount($this->priceSum(), $this->price_adjustment, (float) $this->discount_amount);
    }

    /**
     * Údaje na úhradu prevodom (e-mail aj verejný detail). Null, ak sa neplatí
     * prevodom, objednávka je stornovaná/archivovaná alebo obchod nemá IBAN (config/shop.php).
     */
    public function paymentInstructions(): ?array
    {
        $iban = config('shop.bank.iban');
        $status = OrderStatus::fromOrder($this);

        if (! $iban
            || $this->paymentMethod?->type !== 'bank_transfer'
            || in_array($status, [OrderStatus::Cancelled, OrderStatus::Archived], true)) {
            return null;
        }

        return [
            'iban'   => $iban,
            'swift'  => config('shop.bank.swift'),
            'holder' => config('shop.bank.holder'),
            // Variabilný symbol = číslice čísla objednávky (2026-10-0040 → 2026100040, max. 10 číslic).
            'variable_symbol' => substr(preg_replace('/\D/', '', (string) $this->serial_number), 0, 10),
            'amount' => $this->grandTotal(),
            'note'   => 'Objednávka ' . $this->serial_number,
        ];
    }

    public function grandTotal(): float
    {
        return round(max(0, $this->priceSum() - (float) $this->discount_amount + $this->adjustmentAmount()) + (float) $this->shipping_price + (float) $this->payment_fee, 2);
    }

    public function priceSum(): float
    {
        return round($this->orderProducts->sum(function ($item) {
            $storno = (int) ($item->storno ?? 0);
            if ($storno > 0) {
                return round(max(0, (int) $item->quantity - $storno) * (float) $item->price, 2);
            }

            return (float) $item->total;
        }), 2);
    }

    /**
     * Rozpis základu DPH, DPH a celkovej sumy z aktívnych položiek (po odrátaní storna),
     * zľavy/úpravy ceny, dopravy a poplatku za platbu.
     *
     * @return array{net: float, vat: float, gross: float}
     */
    public function vatBreakdown(): array
    {
        $items = $this->orderProducts;
        $grossItemsTotal = $this->priceSum();
        $discount = (float) ($this->discount_amount ?? 0);
        $adjustment = $this->adjustmentAmount();
        $factor = $grossItemsTotal > 0
            ? max(0.0, ($grossItemsTotal - $discount + $adjustment) / $grossItemsTotal)
            : 0.0;

        $net = 0.0;
        foreach ($items as $item) {
            $activeQty = max(0, (int) $item->quantity - (int) ($item->storno ?? 0));
            if ($activeQty === 0) {
                continue;
            }
            $lineGross = (int) ($item->storno ?? 0) > 0
                ? round($activeQty * (float) $item->price, 2)
                : (float) $item->total;
            $adjustedGross = $lineGross * $factor;
            $rate = (float) ($item->product_details->vat ?? $item->product?->vat ?? 23);
            $net += $adjustedGross / (1 + ($rate / 100));
        }

        $extrasGross = (float) ($this->shipping_price ?? 0) + (float) ($this->payment_fee ?? 0);
        $net += $extrasGross / 1.23;

        $gross = $this->grandTotal();
        $net = round($net, 2);

        return [
            'net' => $net,
            'vat' => round($gross - $net, 2),
            'gross' => $gross,
        ];
    }

    public function getProductOrderSumAttribute()
    {
        return $this->orderProducts->sum('quantity');
    }

    public function isStorned()
    {
        if ($this->status === OrderStatus::Cancelled) {
            return true;
        }

        $ordered = (int) $this->orderProducts->sum('quantity');

        return $ordered > 0 && (int) $this->productStornoSum() === $ordered;
    }

    public function productStornoSum()
    {
        return $this->orderProducts->sum('storno');
    }

    public function isFinished()
    {
        if ($this->isStorned()) {
            return false;
        }

        return $this->shippingRequiredQuantity() === $this->stockExpedition;
    }

    public function shippintPercentageCalculator()
    {
        if ($this->shippingRequiredQuantity() == 0) {
            return 'Prázdna objednávka';
        }

        return $this->shippingPercentage().'%';
    }

    public function shippingRequiredQuantity()
    {
        return max(0, $this->productOrderSum - $this->productStornoSum());
    }

    public function shippingRemainingQuantity()
    {
        return max(0, $this->shippingRequiredQuantity() - $this->stockExpedition);
    }

    public function shippingPercentage()
    {
        if ($this->shippingRequiredQuantity() == 0) {
            return 0;
        }

        return round(min(100, ($this->stockExpedition / $this->shippingRequiredQuantity()) * 100), 1);
    }

    public function shippingStatusLabel()
    {
        if ($this->isStorned()) {
            return 'Stornovaná';
        }

        if ($this->shippingRequiredQuantity() == 0) {
            return 'Prázdna';
        }

        if ($this->isFinished()) {
            return 'Vybavená';
        }

        if ($this->stockExpedition > 0) {
            return 'Čiastočne vybavená';
        }

        return 'Nevybavená';
    }

    public function getStockExpeditionAttribute()
    {
        // Ak je relácia eager-loadnutá (napr. v zozname objednávok), sčítaj z pamäte;
        // inak agreguj priamo v DB namiesto hydratácie všetkých riadkov skladu.
        if ($this->relationLoaded('stocks')) {
            return (int) $this->stocks->sum('quantity');
        }

        return (int) $this->stocks()->sum('quantity');
    }

    public function scopeFilter($query, $filters)
    {
        return $filters->apply($query);
    }
}
