<?php

namespace App\Models\OrderTracking;

use App\Models\User;
use App\Support\Action;
use App\Support\ScopeResolvable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DealStage extends Model implements ScopeResolvable
{
    use HasFactory;

    protected $primaryKey = 'deal_stage_id';

    protected $keyType = 'int';

    public $incrementing = true;

    /** Stages that get a handler (deal-handlers.md, v7.5). */
    public const CLAIMABLE = ['accounting', 'purchasing', 'inventory', 'technical', 'invoice', 'delivery', 'collection'];

    /** Statuses in which the handler may change. */
    public const HANDLER_OPEN = ['in_progress', 'partial', 'returned', 'ready'];

    protected $fillable = ['deal_id', 'stage', 'status', 'started_at', 'completed_at', 'handler_user_id'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id', 'deal_id');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handler_user_id', 'id');
    }

    /**
     * Open work at the stage: an active deal whose row is in_progress, partial or
     * returned, leaving out Accounting deals waiting for the head's approval.
     */
    public function scopeOpenWork(Builder $query, string $stage): Builder
    {
        return $query
            ->where('stage', $stage)
            ->whereIn('status', ['in_progress', 'partial', 'returned'])
            ->whereHas('deal', fn (Builder $deal) => $deal->where('status', 'active'))
            ->when($stage === 'accounting', fn (Builder $accounting) => $accounting
                ->whereDoesntHave('deal.review', fn (Builder $review) => $review
                    ->whereNotNull('validated_at')
                    ->whereNull('approved_at')
                    ->whereNull('held_at')));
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
        // On a deal's stage they must also be its handler (v7.5); an unsaved
        // stage has no deal and asks only "may they work this stage at all".
        if ($scope === 'own' && $action === Action::TRACKING_ACT) {
            return StageAssignment::where('user_id', $user->getKey())
                ->where('stage', $this->stage)
                ->exists()
                && (! $this->exists || (int) $this->handler_user_id === (int) $user->getKey());
        }

        return false;
    }
}
