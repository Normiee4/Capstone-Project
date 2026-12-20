<?php

namespace App\Models\OrderTracking;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * supplier_code is not fillable: the server sets it once.
 */
class Supplier extends Model
{
    protected $primaryKey = 'supplier_id';

    protected $attributes = [
        'default_ewt' => false,
    ];

    protected $fillable = [
        'name',
        'address_1',
        'address_2',
        'phone',
        'mobile',
        'contact_person_1',
        'contact_person_2',
        'email',
        'tin',
        'default_payment_term_id',
        'default_ewt',
    ];

    protected function casts(): array
    {
        return [
            'default_payment_term_id' => 'integer',
            'default_ewt' => 'boolean',
        ];
    }

    public function defaultPaymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class, 'default_payment_term_id', 'id');
    }
}
