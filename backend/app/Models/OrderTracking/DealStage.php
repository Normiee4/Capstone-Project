<?php

namespace App\Models\OrderTracking;

use App\Models\User;
use App\Support\Action;
use App\Support\ScopeResolvable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DealStage extends Model implements ScopeResolvable
{
    use HasFactory;

    protected $primaryKey = 'deal_stage_id';

    protected $keyType = 'int';

    public $incrementing = true;

    protected $fillable = ['deal_id', 'stage', 'status', 'started_at', 'completed_at'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id', 'deal_id');
    }

    public function resolveScope(User $user, string $action, string $scope): bool
    {
        if (! in_array($action, [Action::TRACKING_ACT, Action::TRACKING_STAGE_APPROVE, Action::TRACKING_STAGE_MOVE], true)) {
            return false;
        }
        if ($scope === 'all') {
            return true;
        }
        // A department head: the stage their department owns (v7.2).
        if ($scope === 'department') {
            return $user->departmentStage() === $this->stage;
        }
        // An employee works through an assignment, and never approves or moves.
        if ($scope === 'own' && $action === Action::TRACKING_ACT) {
            return StageAssignment::where('user_id', $user->getKey())
                ->where('stage', $this->stage)
                ->exists();
        }

        return false;
    }
}
