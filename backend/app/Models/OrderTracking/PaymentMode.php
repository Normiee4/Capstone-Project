<?php

namespace App\Models\OrderTracking;

use Illuminate\Database\Eloquent\Model;

class PaymentMode extends Model
{
    protected $fillable = ['name', 'is_active'];
    protected function casts(): array { return ['is_active' => 'boolean']; }
}
