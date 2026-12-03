<?php

namespace App\Models\OrderTracking;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DealItem extends Model
{
    use HasFactory;

    protected $primaryKey = 'deal_item_id';
    protected $keyType = 'int';
    public $incrementing = true;

    protected $fillable = ['deal_id', 'product_name', 'quantity', 'unit_price'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_price' => 'decimal:2'];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id', 'deal_id');
    }
}
