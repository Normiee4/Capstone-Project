<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\DealStageCompleted;
use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealReview;
use App\Models\OrderTracking\DealStage;
use App\Models\OrderTracking\SalesInvoice;
use App\Models\OrderTracking\StageEvent;
use App\Models\User;
use App\Modules\OrderTracking\Chain\ChainRunner;
use App\Modules\OrderTracking\Chain\StageReady;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Move to next stage" (v6.0). Finishing a stage's work makes it ready; this
 * moves the deal on. Moving Collection is "Close deal" (v7.2): it completes
 * the deal and starts no stage.
 */
class StageMoveService
{
    public const MOVABLE = ['accounting', 'purchasing', 'inventory', 'technical', 'invoice', 'delivery', 'collection'];

    private const NEXT = [
        'accounting' => 'purchasing',
        'purchasing' => 'inventory',
        'inventory' => 'technical',
        'technical' => 'invoice',
        'invoice' => 'delivery',
        'delivery' => 'collection',
        'collection' => null,
    ];

    private const STAGE_ORDER = [
        'lead_crm',
        'accounting',
        'purchasing',
        'inventory',
        'technical',
        'invoice',
        'delivery',
        'collection',
    ];

    /**
     * @return array{failure: array{check_name: string, reason: string}}|array{
     *     deal_id: int, stage: string, next_stage: string|null, stages: array<string, string>
     * }
     */
    public function move(Deal $deal, string $stageKey, User $actor, ?bool $technicalRequired = null): array
    {
        return DB::transaction(function () use ($deal, $stageKey, $actor, $technicalRequired): array {
            $lockedDeal = Deal::query()->whereKey($deal->deal_id)->lockForUpdate()->firstOrFail();
            abort_if($lockedDeal->status !== 'active', 409);

            /** @var Collection<string, DealStage> $stages */
            $stages = $deal->stages()->orderBy('deal_stage_id')->lockForUpdate()->get()->keyBy('stage');
            $stage = $stages->get($stageKey) ?? abort(404);
            abort_if(in_array($stage->status, ['done', 'not_required'], true), 409);

            $failure = (new ChainRunner([new StageReady]))->run([
                'stage' => $stageKey,
                'status' => $stage->status,
            ]);

            if ($failure !== null) {
                return $this->recordFailure($deal, $stageKey, $actor, $failure->toArray());
            }

            $at = now();
            $stage->status = 'done';
            $stage->completed_at = $at;
            $stage->save();

            $skipped = match (true) {
                $stageKey === 'accounting' && $this->isServiceOnly($deal) => ['purchasing', 'inventory', 'technical'],
                $stageKey === 'inventory' && $technicalRequired === false => ['technical'],
                default => [],
            };

            foreach ($skipped as $skippedKey) {
                $stages[$skippedKey]->forceFill([
                    'status' => 'not_required',
                    'started_at' => null,
                    'completed_at' => null,
                ])->save();
            }

            $nextKey = $skipped === [] ? self::NEXT[$stageKey] : 'invoice';
            if ($nextKey === null) {
                $this->closeDeal($lockedDeal, $actor);
            } else {
                $next = $stages[$nextKey];
                $next->status = 'in_progress';
                $next->started_at ??= $at;
                $next->completed_at = null;
                $next->save();
            }

            $payload = ['stage' => $stageKey, 'next_stage' => $nextKey];
            if ($stageKey === 'inventory') {
                $payload['technical_required'] = $technicalRequired;
            }

            StageEvent::create([
                'deal_id' => $deal->deal_id,
                'stage' => $stageKey,
                'event_type' => 'stage.moved',
                'actor_user_id' => $actor->getKey(),
                'payload' => $payload,
            ]);

            DB::afterCommit(function () use ($deal, $stage, $stageKey, $actor, $payload): void {
                event(new TrackingActionCompleted($deal, $stageKey, $actor, 'stage.moved', $payload));
                event(new DealStageCompleted($deal, $stage, $actor, 'stage.moved', $payload));
            });

            return [
                'deal_id' => $deal->deal_id,
                'stage' => $stageKey,
                'next_stage' => $nextKey,
                'stages' => $this->statuses($stages),
            ];
        });
    }

    private function closeDeal(Deal $deal, User $actor): void
    {
        $deal->forceFill(['status' => 'completed'])->save();

        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'collection',
            'event_type' => 'collection.completed',
            'actor_user_id' => $actor->getKey(),
            'payload' => [
                'invoice_id' => SalesInvoice::query()->where('deal_id', $deal->deal_id)->where('status', 'issued')->value('invoice_id'),
            ],
        ]);
    }

    private function isServiceOnly(Deal $deal): bool
    {
        return (bool) DealReview::query()->where('deal_id', $deal->deal_id)->value('service_only');
    }

    /**
     * @param  Collection<string, DealStage>  $stages
     * @return array<string, string>
     */
    private function statuses(Collection $stages): array
    {
        $statuses = [];
        foreach (self::STAGE_ORDER as $key) {
            $statuses[$key] = $stages->get($key)?->status ?? 'not_started';
        }

        return $statuses;
    }

    private function recordFailure(Deal $deal, string $stageKey, User $actor, array $failure): array
    {
        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => $stageKey,
            'event_type' => 'check.failed',
            'actor_user_id' => $actor->getKey(),
            'payload' => $failure,
        ]);

        DB::afterCommit(function () use ($deal, $stageKey, $actor, $failure): void {
            event(new TrackingActionCompleted($deal, $stageKey, $actor, 'check.failed', $failure));
        });

        return ['failure' => $failure];
    }
}
