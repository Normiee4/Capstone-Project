<?php

namespace App\Models\OrderTracking;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReceivingReportItem extends Model
{
    use HasFactory;

    protected $primaryKey = 'rr_item_id';
    protected $keyType = 'int';
    public $incrementing = true;

    protected $fillable = [
        'rr_id',
        'po_item_id',
        'quantity_received',
    ];

    protected function casts(): array
    {
        return [
            'rr_id' => 'integer',
            'po_item_id' => 'integer',
            'quantity_received' => 'integer',
        ];
    }

    public function receivingReport(): BelongsTo
    {
        return $this->belongsTo(ReceivingReport::class, 'rr_id', 'rr_id');
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class, 'po_item_id', 'po_item_id');
    }

    public function serials(): HasMany
    {
        return $this->hasMany(ItemSerial::class, 'rr_item_id', 'rr_item_id');
    }
}
