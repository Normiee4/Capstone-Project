<?php

namespace App\Models\OrderTracking;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReceivingReport extends Model
{
    use HasFactory;

    protected $primaryKey = 'rr_id';

    protected $keyType = 'int';

    public $incrementing = true;

    protected $fillable = [
        'rr_number',
        'po_id',
        'dr_number',
        'supplier_invoice_number',
        'status',
        'posted_by',
        'posted_at',
    ];

    protected function casts(): array
    {
        return [
            'po_id' => 'integer',
            'posted_by' => 'integer',
            'posted_at' => 'datetime',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'po_id', 'po_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReceivingReportItem::class, 'rr_id', 'rr_id');
    }
}
