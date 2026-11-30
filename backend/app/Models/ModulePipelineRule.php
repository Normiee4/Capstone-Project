<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModulePipelineRule extends Model
{
    protected $primaryKey = 'rule_id';

    protected $keyType = 'int';

    public $incrementing = true;

    protected $fillable = [
        'module_id',
        'field_name',
        'rule_type',
        'rule_value',
        'error_message',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'module_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id', 'module_id');
    }
}
