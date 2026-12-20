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
        'product_id',
        'description',
        'quantity_ordered',
        'unit_cost',
        'total',
        'quantity_received',
    ];

    protected function casts(): array
    {
        return [
            'po_id' => 'integer',
            'deal_item_id' => 'integer',
            'product_id' => 'integer',
            'quantity_ordered' => 'integer',
            'unit_cost' => 'decimal:2',
            'total' => 'decimal:2',
            'quantity_received' => 'integer',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'po_id', 'po_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    public function dealItem(): BelongsTo
    {
        return $this->belongsTo(DealItem::class, 'deal_item_id', 'deal_item_id');
    }
}
