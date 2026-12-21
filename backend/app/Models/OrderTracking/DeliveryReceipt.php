<?php

namespace App\Models\OrderTracking;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Zentra's own delivery receipt to the client, issued with a sales invoice.
 * It is unrelated to the supplier DR number on a receiving report.
 */
class DeliveryReceipt extends Model
{
    protected $primaryKey = 'dr_id';

    protected $fillable = [
        'dr_number',
        'deal_id',
        'invoice_id',
    ];

    protected function casts(): array
    {
        return [
            'deal_id' => 'integer',
            'invoice_id' => 'integer',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id', 'deal_id');
    }

    public function salesInvoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'invoice_id', 'invoice_id');
    }
}
