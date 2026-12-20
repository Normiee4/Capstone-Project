<?php

namespace App\Models;

use Database\Factories\ModuleRecordFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModuleRecord extends Model
{
    /** @use HasFactory<ModuleRecordFactory> */
    use HasFactory;

    protected $primaryKey = 'record_id';

    protected $keyType = 'int';

    public $incrementing = true;

    protected $fillable = [
        'module_id',
        'department_id',
        'assigned_to',
        'aggregate_key',
        'external_id',
        'status',
        'payload',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'module_id' => 'integer',
            'department_id' => 'integer',
            'assigned_to' => 'integer',
            'payload' => 'array',
        ];
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id', 'module_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id', 'department_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to', 'id');
    }
}
