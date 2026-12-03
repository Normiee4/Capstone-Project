<?php

namespace App\Models\OrderTracking;

use App\Models\User;
use App\Modules\IAM\Services\AuditService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StageAssignment extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'stage'];

    protected static function booted(): void
    {
        static::created(function (StageAssignment $assignment) {
            app(AuditService::class)->log('tracking.assignment.updated', $assignment, [
                'operation' => 'created',
                'target_user_id' => $assignment->user_id,
                'stage' => $assignment->stage,
            ]);
        });

        static::deleted(function (StageAssignment $assignment) {
            app(AuditService::class)->log('tracking.assignment.updated', $assignment, [
                'operation' => 'removed',
                'target_user_id' => $assignment->user_id,
                'stage' => $assignment->stage,
            ]);
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
