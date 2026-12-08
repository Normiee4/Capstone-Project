<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\DealStageCompleted;
use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealReview;
use App\Models\OrderTracking\StageEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AccountingApprovalService
{
    /**
     * @return array{
     *     deal_review_id: int,
     *     deal_id: int,
     *     approved_by: int,
     *     approved_at: string,
     *     stages: array{accounting: string, purchasing: string}
     * }
     */
    public function approve(Deal $deal, User $actor): array
    {
        return DB::transaction(function () use ($deal, $actor): array {
            $review = DealReview::query()
                ->where('deal_id', $deal->deal_id)
                ->lockForUpdate()
                ->first();

            if ($review !== null && ($review->approved_at !== null || $review->approved_by !== null)) {
                abort(409);
            }

            if ($review === null || $review->validated_at === null) {
                abort(422);
            }

            $approvedAt = now();
            $approvedAtIso = $approvedAt->toISOString();
            $review->approved_by = $actor->getKey();
            $review->approved_at = $approvedAt;
            $review->save();

            $accountingStage = $deal->stages()
                ->where('stage', 'accounting')
                ->lockForUpdate()
                ->firstOrFail();
            $purchasingStage = $deal->stages()
                ->where('stage', 'purchasing')
                ->lockForUpdate()
                ->firstOrFail();

            $accountingStage->status = 'done';
            $accountingStage->completed_at = $approvedAt;
            $accountingStage->save();

            $purchasingStage->status = 'in_progress';
            $purchasingStage->started_at ??= $approvedAt;
            $purchasingStage->save();

            $eventPayload = [
                'deal_review_id' => $review->deal_review_id,
                'validated_by' => $review->validated_by,
                'approved_by' => $actor->getKey(),
                'approved_at' => $approvedAtIso,
            ];

            StageEvent::create([
                'deal_id' => $deal->deal_id,
                'stage' => 'accounting',
                'event_type' => 'review.approved',
                'actor_user_id' => $actor->getKey(),
                'payload' => $eventPayload,
            ]);

            DB::afterCommit(function () use ($deal, $accountingStage, $actor, $eventPayload): void {
                event(new TrackingActionCompleted(
                    $deal,
                    'accounting',
                    $actor,
                    'review.approved',
                    $eventPayload,
                ));
                event(new DealStageCompleted(
                    $deal,
                    $accountingStage,
                    $actor,
                    'review.approved',
                    $eventPayload,
                ));
            });

            return [
                'deal_review_id' => $review->deal_review_id,
                'deal_id' => $deal->deal_id,
                'approved_by' => $actor->getKey(),
                'approved_at' => $approvedAtIso,
                'stages' => [
                    'accounting' => $accountingStage->status,
                    'purchasing' => $purchasingStage->status,
                ],
            ];
        });
    }
}
