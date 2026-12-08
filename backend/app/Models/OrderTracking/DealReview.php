<?php

namespace App\Models\OrderTracking;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DealReview extends Model
{
    protected $primaryKey = 'deal_review_id';
    protected $keyType = 'int';
    public $incrementing = true;

    protected $fillable = [
        'deal_review_id',
        'deal_id',
        'payment_mode_id',
        'payment_term_id',
        'vat_type_id',
        'sale_category',
        'is_government',
        'withholding_2307_rate_id',
        'subtotal',
        'vat_amount',
        'withholding_amount',
        'total',
        'validated_by',
        'approved_by',
        'validated_at',
        'approved_at',
        'return_reason',
    ];

    protected function casts(): array
    {
        return [
            'deal_id' => 'integer',
            'payment_mode_id' => 'integer',
            'payment_term_id' => 'integer',
            'vat_type_id' => 'integer',
            'is_government' => 'boolean',
            'withholding_2307_rate_id' => 'integer',
            'subtotal' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'withholding_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'validated_by' => 'integer',
            'approved_by' => 'integer',
            'validated_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id', 'deal_id');
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by', 'id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by', 'id');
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
