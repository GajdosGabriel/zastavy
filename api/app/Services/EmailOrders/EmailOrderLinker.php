<?php

namespace App\Services\EmailOrders;

use App\Models\EmailOrderDraft;
use App\Models\Order;
use App\Models\OrderMessage;
use App\Models\SalesQuote;
use App\Services\StaffAlerts;
use App\Services\SystemLog\Recorder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Priradenie prijatého e-mailu k existujúcej objednávke alebo cenovej ponuke:
 * mail aj s prílohami prejde do ich konverzácie. Ručne ho robí obsluha,
 * samo sa urobí pri odpovedi, pri ktorej niet o čom pochybovať (autoTarget).
 *
 * Priradený mail má stav `linked` – na rozdiel od `created` z neho nič
 * nevzniklo, a preto sa podľa neho ani neurčuje konverzácia v Accounte.
 */
class EmailOrderLinker
{
    private const QUOTE_NUMBER = '/\bCP-\d{4}-\d{4,}\b/i';

    private const ORDER_NUMBER = '/(?<![\w-])\d{4}-\d{2}-\d{4,}(?![\w-])/';

    private const REPLY_SUBJECT = '/^\s*(?:\[[^\]]*\]\s*)*(?:re|odp|aw)\s*:/iu';

    /** Ako dlho po maili sa odpoveď s rovnakým predmetom ešte priradí sama. */
    private const THREAD_DAYS = 180;

    /**
     * @param  string|null  $body  text bez citácie (reply_text z Accountu); inak sa odreže tu
     */
    public function link(EmailOrderDraft $draft, Order|SalesQuote $target, bool $auto = false, ?string $body = null): void
    {
        DB::transaction(function () use ($draft, $target, $auto, $body) {
            $draft = EmailOrderDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();

            if ($draft->order_id || $draft->sales_quote_id) {
                throw ValidationException::withMessages(['target' => ['E-mail už je priradený.']]);
            }

            // Prijatá ponuka žije ďalej ako objednávka.
            if ($target instanceof SalesQuote && $target->order_id && $target->order && ! $target->order->trashed()) {
                $target = $target->order;
            }

            $text = trim((string) $body) ?: self::withoutQuotation((string) $draft->body);
            $subject = $draft->subject && ! preg_match(self::REPLY_SUBJECT, $draft->subject) ? $draft->subject."\n\n" : '';
            $attributes = [
                'direction' => 'customer',
                'kind' => 'message',
                'author' => Str::limit($draft->from_name ?: ($draft->from_email ?: 'e-mail'), 150, ''),
                'body' => Str::limit(trim($subject.$text), 20000, ''),
                // Ručne priradený mail obsluha práve čítala.
                'read_at' => $auto ? null : now(),
                'created_at' => $draft->received_at ?? now(),
            ];

            if ($target instanceof Order) {
                $message = $draft->account_message_id
                    ? OrderMessage::firstOrCreate(
                        ['order_id' => $target->id, 'account_message_id' => $draft->account_message_id],
                        $attributes,
                    )
                    : OrderMessage::create(['order_id' => $target->id] + $attributes);
                $holder = $message;
            } else {
                $message = $target->messages()->create($attributes);
                // Prílohy ponuky sú spoločné pre celú ponuku, nie pre jednu správu.
                $holder = $target;
            }

            // Správa, ktorú už doručil Account, svoje prílohy má.
            if ($message->wasRecentlyCreated) {
                $draft->attachments()->update(['attachable_type' => $holder->getMorphClass(), 'attachable_id' => $holder->id]);
            }

            $this->markLinked($draft, $target, $auto);

            if ($auto && $message->wasRecentlyCreated) {
                $message instanceof OrderMessage ? StaffAlerts::orderMessage($message) : StaffAlerts::quoteMessage($message);
            }
        });
    }

    /** Account mail medzičasom priradil a doručil k objednávke sám – návrh sa tým uzavrie. */
    public function closeDelivered(string $accountMessageId, Order $order): void
    {
        $draft = EmailOrderDraft::where('account_message_id', $accountMessageId)
            ->whereNull('order_id')->whereNull('sales_quote_id')->first();

        if ($draft) {
            $this->markLinked($draft, $order, auto: true);
        }
    }

    /**
     * Kam odpoveď patrí bez pochýb. Účet v Accounte na to nestačí – nepriradená
     * konverzácia je spoločná pre všetky maily odosielateľa. Preto len odpoveď
     * („Re:“) od toho istého človeka, ktorá
     *  - má v predmete číslo jeho ponuky alebo objednávky, alebo
     *  - má predmet zhodný s jeho skorším mailom, z ktorého ponuka či objednávka vznikla.
     */
    public function autoTarget(EmailOrderDraft $draft): Order|SalesQuote|null
    {
        $email = Str::lower((string) $draft->from_email);

        if ($email === '' || ! preg_match(self::REPLY_SUBJECT, (string) $draft->subject)) {
            return null;
        }

        $numbered = $this->byNumbers((string) $draft->subject)
            ->filter(fn ($target) => $this->emailOf($target) === $email);

        if ($numbered->isNotEmpty()) {
            return $numbered->count() === 1 ? $numbered->first() : null;
        }

        $subject = self::normalizedSubject($draft->subject);

        if ($subject === '') {
            return null;
        }

        $earlier = EmailOrderDraft::where('from_email', $draft->from_email)
            ->whereKeyNot($draft->id)
            ->where(fn ($q) => $q->whereNotNull('order_id')->orWhereNotNull('sales_quote_id'))
            ->where('received_at', '>=', now()->subDays(self::THREAD_DAYS))
            ->latest('received_at')->latest('id')->get()
            ->first(fn (EmailOrderDraft $d) => self::normalizedSubject($d->subject) === $subject);

        $target = $earlier?->order_id ? $earlier->order : $earlier?->salesQuote;

        return $target instanceof Order && $target->trashed() ? null : $target;
    }

    /**
     * Ponuka pre obsluhu: kam by mail mohol patriť, alebo výsledok hľadania.
     *
     * @return array<int, array<string, mixed>>
     */
    public function targets(EmailOrderDraft $draft, string $search = ''): array
    {
        $found = collect();
        $add = function (iterable $targets, string $reason) use ($found) {
            foreach ($targets as $target) {
                if ($target instanceof SalesQuote && $target->order && ! $target->order->trashed()) {
                    $target = $target->order;
                }
                $key = ($target instanceof Order ? 'o' : 'q').$target->id;
                if (! $found->has($key)) {
                    $found->put($key, $this->describe($target, $reason));
                }
            }
        };

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';

            $add(Order::where(fn ($q) => $q->where('serial_number', 'like', $like)->orWhere('name', 'like', $like)->orWhere('email', 'like', $like)
                ->orWhereHas('customer', fn ($c) => $c->where('company', 'like', $like)))->latest('id')->limit(10)->get(), 'hľadanie');
            $add(SalesQuote::with('order')->where(fn ($q) => $q->where('number', 'like', $like)->orWhere('title', 'like', $like)
                ->orWhere('customer->email', 'like', $like)->orWhere('customer->company', 'like', $like))->latest('id')->limit(10)->get(), 'hľadanie');

            return $found->values()->all();
        }

        $add($this->byNumbers($draft->subject."\n".$draft->body), 'číslo v e-maile');

        if ($draft->account_conversation_id) {
            $siblings = EmailOrderDraft::where('account_conversation_id', $draft->account_conversation_id)->whereKeyNot($draft->id)
                ->where(fn ($q) => $q->whereNotNull('order_id')->orWhereNotNull('sales_quote_id'))
                ->with(['order', 'salesQuote'])->latest('id')->limit(10)->get();
            $add($siblings->map(fn ($d) => $d->order_id ? $d->order : $d->salesQuote)->filter(fn ($t) => $t && ! ($t instanceof Order && $t->trashed())),
                'skorší e-mail odosielateľa');
        }

        if ($draft->from_email) {
            $add(Order::where('email', $draft->from_email)->latest('id')->limit(5)->get(), 'e-mail odosielateľa');
            $add(SalesQuote::with('order')->where('customer->email', $draft->from_email)->latest('id')->limit(5)->get(), 'e-mail odosielateľa');
        }

        if (($draft->preview['customer_status'] ?? null) === 'existing' && ($id = $draft->preview['customer']['id'] ?? null)) {
            $add(Order::where('customer_id', $id)->latest('id')->limit(5)->get(), 'rovnaký zákazník');
        }

        return $found->take(12)->values()->all();
    }

    /** Odpoveď bez citovanej histórie; ak by neostalo nič, vráti celý text. */
    public static function withoutQuotation(string $body): string
    {
        $kept = [];

        foreach (preg_split('/\r?\n/', $body) as $line) {
            if (preg_match('/^\s*>|^\s*-{3,}\s*(?:Original|Pôvodn)|^_{10,}|^\s*(?:po|ut|st|št|pi|so|ne) \d{1,2}\. ?\d{1,2}\. ?\d{4} o \d|(?:napísal\(a\)|napísal|wrote):\s*$/iu', $line)) {
                break;
            }
            $kept[] = $line;
        }

        return trim(implode("\n", $kept)) ?: trim($body);
    }

    private static function normalizedSubject(?string $subject): string
    {
        return Str::lower(Str::squish(preg_replace('/^(?:\s*(?:\[[^\]]*\]|(?:re|odp|aw|fw|fwd)\s*:))+/iu', '', (string) $subject)));
    }

    /** @return Collection<int, Order|SalesQuote> */
    private function byNumbers(string $text): Collection
    {
        preg_match_all(self::QUOTE_NUMBER, $text, $quotes);
        preg_match_all(self::ORDER_NUMBER, $text, $orders);

        return collect()
            ->concat($quotes[0] ? SalesQuote::with('order')->whereIn('number', array_map('strtoupper', $quotes[0]))->get() : [])
            ->concat($orders[0] ? Order::whereIn('serial_number', $orders[0])->get() : []);
    }

    private function emailOf(Order|SalesQuote $target): string
    {
        return Str::lower((string) ($target instanceof Order ? $target->email : ($target->customer['email'] ?? '')));
    }

    private function markLinked(EmailOrderDraft $draft, Order|SalesQuote $target, bool $auto): void
    {
        $isOrder = $target instanceof Order;

        $draft->update([
            'status' => EmailOrderDraft::LINKED,
            'order_id' => $isOrder ? $target->id : null,
            'sales_quote_id' => $isOrder ? null : $target->id,
            'auto_created' => $auto,
            'error' => null,
        ]);

        Recorder::info($isOrder ? 'order' : 'quote', 'email_linked',
            'E-mail priradený k '.($isOrder ? 'objednávke '.($target->serial_number ?? '#'.$target->id) : 'ponuke '.$target->number),
            status: $auto ? 'auto' : 'manual', recipient: $draft->from_email,
            context: ['draft' => $draft->id] + ($isOrder ? ['order' => $target->uuid] : ['quote' => $target->id]));
    }

    /** @return array<string, mixed> */
    private function describe(Order|SalesQuote $target, string $reason): array
    {
        $isOrder = $target instanceof Order;

        return [
            'type' => $isOrder ? 'order' : 'quote',
            'id' => $target->id,
            'number' => ($isOrder ? $target->serial_number : $target->number) ?? '#'.$target->id,
            'customer' => $isOrder ? (($target->billing->company ?? '') ?: ($target->billing->name ?? $target->name)) : $target->displayName(),
            'date' => $target->created_at?->format('d.m.Y'),
            'reason' => $reason,
        ];
    }
}
