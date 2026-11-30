<?php

namespace App\Models;

use Database\Factories\ModuleFieldFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModuleField extends Model
{
    /** @use HasFactory<ModuleFieldFactory> */
    use HasFactory;

    protected $primaryKey = 'field_id';

    protected $keyType = 'int';

    public $incrementing = true;

    protected $fillable = [
        'module_id',
        'field_name',
        'field_type',
        'is_required',
        'enum_options',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'module_id' => 'integer',
            'is_required' => 'boolean',
            'enum_options' => 'array',
            'sort_order' => 'integer',
        ];
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id', 'module_id');
    }
}
