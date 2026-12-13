<?php

namespace App\Models\OrderTracking;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use HasFactory;

    protected $primaryKey = 'po_id';
    protected $keyType = 'int';
    public $incrementing = true;

    protected $fillable = [
        'deal_id',
        'po_number',
        'source_type',
        'supplier_name',
        'payment_term_id',
        'status',
        'replaces_po_id',
    ];

    protected function casts(): array
    {
        return [
            'deal_id' => 'integer',
            'payment_term_id' => 'integer',
            'replaces_po_id' => 'integer',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id', 'deal_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class, 'po_id', 'po_id');
    }

    public function replaces(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'replaces_po_id', 'po_id');
    }

    public function receivingReports(): HasMany
    {
        return $this->hasMany(ReceivingReport::class, 'po_id', 'po_id');
    }

    public function itemSerials(): HasMany
    {
        return $this->hasMany(ItemSerial::class, 'po_id', 'po_id');
    }
}
