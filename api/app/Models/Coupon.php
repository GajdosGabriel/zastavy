<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Coupon extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        // Len dátum (Y-m-d), nie ISO čas v UTC — inak sa 28. 9. zobrazí ako 2026-09-27T22:00:00Z.
        'valid_from' => 'date:Y-m-d',
        'valid_to'   => 'date:Y-m-d',
    ];

    public function isValid(float $cartTotal, ?string $email = null): bool
    {
        if (! $this->active) {
            return false;
        }

        if ($this->valid_from && Carbon::today()->lt($this->valid_from)) {
            return false;
        }

        if ($this->valid_to && Carbon::today()->gt($this->valid_to)) {
            return false;
        }

        if ($this->usage_limit !== null && $this->used_count >= $this->usage_limit) {
            return false;
        }

        if ($this->min_order_price !== null && $cartTotal < (float) $this->min_order_price) {
            return false;
        }

        if (filled($this->email) && $email !== null && trim($email) !== '') {
            if (mb_strtolower(trim($this->email)) !== mb_strtolower(trim($email))) {
                return false;
            }
        }

        return true;
    }

    public function calculateDiscount(float $cartTotal): float
    {
        if ($this->type === 'percent') {
            return round($cartTotal * (min(100.0, (float) $this->value) / 100), 2);
        }

        return min((float) $this->value, $cartTotal);
    }
}
