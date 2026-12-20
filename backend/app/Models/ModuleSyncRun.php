<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModuleSyncRun extends Model
{
    protected $primaryKey = 'sync_run_id';

    public $timestamps = false;

    protected $fillable = [
        'module_id',
        'status',
        'found_count',
        'added_count',
        'updated_count',
        'rejected_count',
        'message',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'found_count' => 'integer',
            'added_count' => 'integer',
            'updated_count' => 'integer',
            'rejected_count' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id', 'module_id');
    }
}
