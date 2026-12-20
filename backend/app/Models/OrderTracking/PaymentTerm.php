<?php

namespace App\Models\OrderTracking;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class PaymentTerm extends Model
{
    protected $fillable = ['name', 'type', 'days', 'is_active'];

    protected function casts(): array
    {
        return ['days' => 'integer', 'is_active' => 'boolean'];
    }

    public static function activeSupplierTermRule(): Exists
    {
        return Rule::exists('payment_terms', 'id')
            ->where('type', 'supplier')
            ->where('is_active', true);
    }
}
