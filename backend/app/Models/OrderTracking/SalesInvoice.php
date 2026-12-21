<?php

namespace App\Models\OrderTracking;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SalesInvoice extends Model
{
    protected $primaryKey = 'invoice_id';

    protected $keyType = 'int';

    public $incrementing = true;

    protected $fillable = [
        'invoice_id',
        'invoice_number',
        'document_type',
        'deal_id',
        'si_date',
        'payment_mode_id',
        'payment_term_id',
        'vat_type_id',
        'sale_category',
        'is_government',
        'withholding_2307_rate_id',
        'gross',
        'vat_amount',
        'net',
        'withholding_amount',
        'total',
        'gross_profit',
        'status',
        'cert_2307_received_on',
    ];

    protected function casts(): array
    {
        return [
            'deal_id' => 'integer',
            'si_date' => 'date:Y-m-d',
            'payment_mode_id' => 'integer',
            'payment_term_id' => 'integer',
            'vat_type_id' => 'integer',
            'is_government' => 'boolean',
            'withholding_2307_rate_id' => 'integer',
            'gross' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'net' => 'decimal:2',
            'withholding_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'gross_profit' => 'decimal:2',
            'cert_2307_received_on' => 'date:Y-m-d',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id', 'deal_id');
    }

    public function deliveryReceipt(): HasOne
    {
        return $this->hasOne(DeliveryReceipt::class, 'invoice_id', 'invoice_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'invoice_id', 'invoice_id');
    }

    public function paymentMode(): BelongsTo
    {
        return $this->belongsTo(PaymentMode::class, 'payment_mode_id', 'id');
    }

    public function paymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class, 'payment_term_id', 'id');
    }

    public function vatType(): BelongsTo
    {
        return $this->belongsTo(VatType::class, 'vat_type_id', 'id');
    }

    public function withholdingRate(): BelongsTo
    {
        return $this->belongsTo(WithholdingRate::class, 'withholding_2307_rate_id', 'id');
    }
}
