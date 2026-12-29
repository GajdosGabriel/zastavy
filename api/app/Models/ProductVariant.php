<?php

namespace App\Models;

use App\Enums\ModelStatus;
use App\Traits\HasModelStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Skladová položka produktu. Nesie cenu, sklad, váhu a EAN.
 */
class ProductVariant extends Model
{
    use HasFactory, SoftDeletes, HasModelStatus;

    protected $guarded = [];

    protected $casts = [
        'status'     => ModelStatus::class,
        'is_default' => 'boolean',
        'published'  => 'boolean',
        'price'      => 'decimal:2',
        'sale_price' => 'decimal:2',
        'lowest_price_30d' => 'decimal:2',
        'discount'   => 'decimal:2',
        'weight'     => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::saving(function (ProductVariant $variant) {
            $price = (float) ($variant->price ?? 0);
            $salePrice = (float) ($variant->sale_price ?? 0);
            $isDiscounted = $salePrice > 0 && $salePrice < $price;

            if (! $isDiscounted) {
                $variant->lowest_price_30d = null;

                return;
            }

            if ($variant->isDirty('lowest_price_30d') && $variant->lowest_price_30d !== null) {
                return;
            }

            if (! $variant->exists) {
                $variant->lowest_price_30d = $price;

                return;
            }

            $wasPrice = (float) ($variant->getOriginal('price') ?? $price);
            $wasSale = (float) ($variant->getOriginal('sale_price') ?? 0);
            $wasDiscounted = $wasSale > 0 && $wasSale < $wasPrice;

            if ($variant->lowest_price_30d === null || (! $wasDiscounted && ($variant->isDirty('sale_price') || $variant->isDirty('price')))) {
                $minLogged = $variant->priceLogs()
                    ->where('recorded_at', '>=', now()->subDays(30))
                    ->min('price');
                $priorActive = $wasDiscounted ? $wasSale : $wasPrice;
                $candidates = array_filter([$minLogged !== null ? (float) $minLogged : null, $priorActive > 0 ? $priorActive : null], fn ($v) => $v !== null && $v > 0);
                $variant->lowest_price_30d = $candidates ? min($candidates) : $price;
            }
        });

        static::saved(function (ProductVariant $variant) {
            if (! $variant->wasRecentlyCreated && ! $variant->wasChanged(['price', 'sale_price'])) {
                return;
            }

            $active = (float) $variant->active_price;
            if ($active <= 0) {
                return;
            }

            if (! \Illuminate\Support\Facades\Schema::hasTable('product_variant_price_logs')) {
                return;
            }

            if (! $variant->wasRecentlyCreated && ! $variant->priceLogs()->exists()) {
                $origPrice = (float) ($variant->getOriginal('price') ?? 0);
                $origSale = (float) ($variant->getOriginal('sale_price') ?? 0);
                $origActive = $origSale > 0 ? $origSale : $origPrice;
                if ($origActive > 0 && $origActive !== $active) {
                    $variant->priceLogs()->create([
                        'price' => $origActive,
                        'recorded_at' => now()->subSecond(),
                    ]);
                }
            }

            $last = $variant->priceLogs()->latest('recorded_at')->latest('id')->first();
            if (! $last || (float) $last->price !== $active) {
                $variant->priceLogs()->create([
                    'price' => $active,
                    'recorded_at' => now(),
                ]);
            }
        });
    }

    public function priceLogs()
    {
        return $this->hasMany(ProductVariantPriceLog::class);
    }

    public function getOmnibusPriceAttribute(): ?float
    {
        $price = (float) ($this->price ?? 0);
        $salePrice = (float) ($this->sale_price ?? 0);

        if ($salePrice <= 0 || $salePrice >= $price) {
            return null;
        }

        return round((float) ($this->lowest_price_30d ?: $price), 2);
    }

    public function setCodeAttribute($value): void
    {
        $this->attributes['code'] = Str::upper(trim((string) $value));
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function attributeValues()
    {
        return $this->belongsToMany(AttributeValue::class);
    }

    public function orderProducts()
    {
        return $this->hasMany(OrderProduct::class);
    }

    public function stocks()
    {
        return $this->hasMany(Stock::class);
    }

    public function image()
    {
        return $this->belongsTo(Image::class);
    }

    public function scopePublished($query)
    {
        return $query->where('published', true);
    }

    public function getActivePriceAttribute()
    {
        if ($this->sale_price > 0) {
            return $this->sale_price;
        }

        return $this->price;
    }

    public function getIsInStockAttribute(): bool
    {
        // Tovar na zákazku je dostupný bez ohľadu na sklad. Reláciu čítame len
        // keď je načítaná — inak by si ju každý variant v zozname dotiahol
        // vlastným dotazom (ProductResource ju nastavuje dopredu).
        if ($this->relationLoaded('product') && $this->product?->made_to_order) {
            return true;
        }

        // quantity === null znamená "sklad sa nesleduje", nie "vypredané".
        return $this->quantity === null || (int) $this->quantity > 0;
    }

    /**
     * Popis kombinácie ("100 × 150 cm / Polyester"). Držíme ho aj v stĺpci name,
     * aby sa dal zobraziť bez načítania pivotu.
     */
    public function buildLabel(): ?string
    {
        $values = $this->relationLoaded('attributeValues')
            ? $this->attributeValues
            : $this->attributeValues()->with('attribute')->get();

        if ($values->isEmpty()) {
            return null;
        }

        return $values
            ->sortBy(fn (AttributeValue $value) => $value->attribute?->sort_order ?? 0)
            ->pluck('value')
            ->implode(' / ');
    }

    public function refreshLabel(): void
    {
        $this->forceFill(['name' => $this->buildLabel()])->save();
    }

    public function getThumbAttribute(): string
    {
        $image = $this->image ?? $this->product?->images->first();

        if ($image) {
            return $image->url;
        }

        return '/images/product-placeholder.svg';
    }

    public function getOrderProductsCount(): int
    {
        return $this->orderProducts()->count();
    }

    public function scopeFilter($query, $filters)
    {
        return $filters->apply($query);
    }
}
