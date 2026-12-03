<?php

namespace App\Models\OrderTracking;

use Illuminate\Database\Eloquent\Model;

class PaymentTerm extends Model
{
    protected $fillable = ['name', 'type', 'days', 'is_active'];
    protected function casts(): array
    {
        return ['days' => 'integer', 'is_active' => 'boolean'];
    }
}
