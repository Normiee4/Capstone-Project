<?php

namespace App\Models\OrderTracking;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemSerial extends Model
{
    use HasFactory;

    protected $primaryKey = 'serial_id';
    public $incrementing = true;

    protected $fillable = [
        'serial_number',
        'rr_item_id',
        'deal_id',
        'po_id',
    ];

    protected function casts(): array
    {
        return [
            'rr_item_id' => 'integer',
            'deal_id' => 'integer',
            'po_id' => 'integer',
        ];
    }

    public function receivingReportItem(): BelongsTo
    {
        return $this->belongsTo(ReceivingReportItem::class, 'rr_item_id', 'rr_item_id');
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id', 'deal_id');
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'po_id', 'po_id');
    }
}
