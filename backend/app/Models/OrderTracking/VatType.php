<?php

namespace App\Models\OrderTracking;

use Illuminate\Database\Eloquent\Model;

class VatType extends Model
{
    protected $fillable = ['name', 'is_active'];
    protected function casts(): array { return ['is_active' => 'boolean']; }
}
