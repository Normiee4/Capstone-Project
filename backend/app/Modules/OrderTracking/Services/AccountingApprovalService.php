<?php

namespace App\Modules\OrderTracking\Services;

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
     *     stages: array<string, string>
     * }
     */
    public function approve(Deal $deal, User $actor, bool $serviceOnly = false): array
    {
        return DB::transaction(function () use ($deal, $actor, $serviceOnly): array {
            $review = DealReview::query()
                ->where('deal_id', $deal->deal_id)
                ->lockForUpdate()
                ->first();

            if ($review !== null
                && ($review->approved_at !== null || $review->approved_by !== null || $review->held_at !== null)) {
                abort(409);
            }

            if ($review === null || $review->validated_at === null) {
                abort(422);
            }

            $approvedAt = now();
            $approvedAtIso = $approvedAt->toISOString();
            $review->approved_by = $actor->getKey();
            $review->approved_at = $approvedAt;
            $review->service_only = $serviceOnly;
            $review->save();

            $accountingStage = $deal->stages()
                ->where('stage', 'accounting')
                ->lockForUpdate()
                ->firstOrFail();

            // v6.0: the deal moves on only through the move action (StageMoveService).
            $accountingStage->status = 'ready';
            $accountingStage->save();

            $stages = ['accounting' => $accountingStage->status];

            $eventPayload = [
                'deal_review_id' => $review->deal_review_id,
                'validated_by' => $review->validated_by,
                'approved_by' => $actor->getKey(),
                'approved_at' => $approvedAtIso,
                'service_only' => $serviceOnly,
            ];

            StageEvent::create([
                'deal_id' => $deal->deal_id,
                'stage' => 'accounting',
                'event_type' => 'review.approved',
                'actor_user_id' => $actor->getKey(),
                'payload' => $eventPayload,
            ]);

            DB::afterCommit(function () use ($deal, $actor, $eventPayload): void {
                event(new TrackingActionCompleted(
                    $deal,
                    'accounting',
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
                'stages' => $stages,
            ];
        });
    }
}
