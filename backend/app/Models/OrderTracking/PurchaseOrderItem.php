<?php

namespace App\Models\OrderTracking;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    use HasFactory;

    protected $primaryKey = 'po_item_id';
    protected $keyType = 'int';
    public $incrementing = true;

    protected $fillable = [
        'po_id',
        'deal_item_id',
        'product_name',
        'quantity',
        'unit_cost',
    ];

    protected function casts(): array
    {
        return [
            'po_id' => 'integer',
            'deal_item_id' => 'integer',
            'quantity' => 'integer',
            'unit_cost' => 'decimal:2',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'po_id', 'po_id');
    }

    public function dealItem(): BelongsTo
    {
        return $this->belongsTo(DealItem::class, 'deal_item_id', 'deal_item_id');
    }
}
