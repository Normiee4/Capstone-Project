<?php

namespace App\Models\OrderTracking;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $primaryKey = 'payment_id';

    protected $fillable = [
        'invoice_id',
        'deal_id',
        'payment_mode_id',
        'amount',
        'paid_at',
        'collection_receipt_number',
        'reference_no',
        'bank',
        'card_term',
        'approval_code',
        'cheque_date',
        'remarks',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'invoice_id' => 'integer',
            'deal_id' => 'integer',
            'payment_mode_id' => 'integer',
            'amount' => 'decimal:2',
            'paid_at' => 'date:Y-m-d',
            'cheque_date' => 'date:Y-m-d',
            'recorded_by' => 'integer',
        ];
    }

    public function paymentMode(): BelongsTo
    {
        return $this->belongsTo(PaymentMode::class, 'payment_mode_id', 'id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
