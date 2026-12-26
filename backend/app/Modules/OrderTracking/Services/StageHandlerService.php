<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealStage;
use App\Models\OrderTracking\StageEvent;
use App\Models\User;
use App\Support\Action;
use Illuminate\Support\Facades\DB;

/**
 * Who handles a deal's stage (deal-handlers.md, v7.5): claim, release and reassign.
 */
class StageHandlerService
{
    private const LABELS = [
        'accounting' => 'Accounting',
        'purchasing' => 'Purchasing',
        'inventory' => 'Inventory',
        'technical' => 'Technical',
        'invoice' => 'Invoicing',
        'delivery' => 'Delivery',
        'collection' => 'Collection',
    ];

    /**
     * May the user handle this stage at all? An unsaved stage skips the handler rule.
     */
    public function eligible(User $user, string $stage): bool
    {
        return $user->hasAction(Action::TRACKING_ACT, new DealStage(['stage' => $stage]));
    }

    /**
     * @return array<string, mixed>
     */
    public function set(Deal $deal, string $stageKey, User $actor, ?int $userId): array
    {
        return DB::transaction(function () use ($deal, $stageKey, $actor, $userId): array {
            $lockedDeal = Deal::query()->whereKey($deal->deal_id)->lockForUpdate()->firstOrFail();
            /** @var DealStage $stage */
            $stage = DealStage::query()
                ->where('deal_id', $deal->deal_id)
                ->where('stage', $stageKey)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if(
                $lockedDeal->status !== 'active' || ! in_array($stage->status, DealStage::HANDLER_OPEN, true),
                409,
                'This stage can change hands only while it is open.',
            );

            $from = $stage->handler_user_id === null ? null : (int) $stage->handler_user_id;
            if ($from === $userId) {
                return $this->response($stage);
            }

            $isHead = $actor->hasAction(Action::TRACKING_STAGE_MOVE, $stage);
            $self = (int) $actor->getKey();

            if ($userId === null) {
                abort_unless($from === $self || $isHead, 403);
                $type = 'stage.released';
            } elseif ($userId === $self) {
                if ($from !== null && ! $isHead) {
                    abort(409, User::query()->whereKey($from)->value('name').' is already handling this deal.');
                }
                $type = $from === null ? 'stage.claimed' : 'stage.reassigned';
            } else {
                abort_unless($isHead, 403);
                $target = User::query()->findOrFail($userId);
                abort_unless($this->eligible($target, $stageKey), 422, "{$target->name} is not assigned to ".self::LABELS[$stageKey].'.');
                $type = 'stage.reassigned';
            }

            $stage->forceFill(['handler_user_id' => $userId])->save();
            $this->record($deal, $stageKey, $actor, $type, ['from_user_id' => $from, 'to_user_id' => $userId]);

            return $this->response($stage);
        });
    }

    /**
     * Releases the open deals an employee handles at a stage, when they lose the
     * assignment that let them handle it. Done stages keep the name as a record.
     */
    public function releaseAll(int $userId, string $stageKey, ?User $actor): void
    {
        DealStage::query()
            ->with('deal')
            ->where('stage', $stageKey)
            ->where('handler_user_id', $userId)
            ->whereIn('status', DealStage::HANDLER_OPEN)
            ->whereHas('deal', fn ($deal) => $deal->where('status', 'active'))
            ->lockForUpdate()
            ->get()
            ->each(function (DealStage $stage) use ($userId, $stageKey, $actor): void {
                $stage->forceFill(['handler_user_id' => null])->save();
                $this->record($stage->deal, $stageKey, $actor, 'stage.released', [
                    'from_user_id' => $userId,
                    'to_user_id' => null,
                    'reason' => 'unassigned',
                ]);
            });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function record(Deal $deal, string $stageKey, ?User $actor, string $type, array $payload): void
    {
        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => $stageKey,
            'event_type' => $type,
            'actor_user_id' => $actor?->getKey(),
            'payload' => $payload,
        ]);

        DB::afterCommit(fn () => event(new TrackingActionCompleted($deal, $stageKey, $actor, $type, $payload)));
    }

    /**
     * @return array<string, mixed>
     */
    private function response(DealStage $stage): array
    {
        $stage->load('handler:id,name');

        return [
            'deal_id' => $stage->deal_id,
            'stage' => $stage->stage,
            'status' => $stage->status,
            'handler' => $stage->handler === null ? null : ['id' => $stage->handler->id, 'name' => $stage->handler->name],
        ];
    }
}
