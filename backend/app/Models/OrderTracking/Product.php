<?php

namespace App\Models\OrderTracking;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * item_code, brand_id, category_id, is_bundle and quantity_on_hand are not
 * fillable: the server sets the first four once, and only receiving changes stock.
 */
class Product extends Model
{
    protected $primaryKey = 'product_id';

    protected $attributes = [
        'is_serialized' => false,
        'is_bundle' => false,
        'reorder_limit' => 0,
        'quantity_on_hand' => 0,
    ];

    protected $fillable = [
        'description',
        'cost_type',
        'is_serialized',
        'reorder_limit',
        'default_selling_price',
    ];

    protected function casts(): array
    {
        return [
            'brand_id' => 'integer',
            'category_id' => 'integer',
            'is_serialized' => 'boolean',
            'is_bundle' => 'boolean',
            'reorder_limit' => 'integer',
            'default_selling_price' => 'decimal:2',
            'quantity_on_hand' => 'integer',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id', 'brand_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id', 'category_id');
    }
}
