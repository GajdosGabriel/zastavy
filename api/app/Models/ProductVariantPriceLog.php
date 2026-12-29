<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductVariantPriceLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'product_variant_id',
        'price',
        'recorded_at',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'recorded_at' => 'datetime',
    ];

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
