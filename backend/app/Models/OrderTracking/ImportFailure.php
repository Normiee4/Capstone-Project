<?php

namespace App\Models\OrderTracking;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ImportFailure extends Model
{
    use HasFactory;

    protected $primaryKey = 'import_failure_id';

    protected $fillable = [
        'bitrix_deal_id',
        'deal_number',
        'failed_check',
        'reason',
        'status',
        'attempts',
        'last_attempt_at',
    ];

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'last_attempt_at' => 'datetime'];
    }
}
