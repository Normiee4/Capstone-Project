<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealReview;
use App\Models\OrderTracking\StageEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AccountingReturnService
{
    /**
     * @return array{
     *     deal_id: int,
     *     stage: string,
     *     status: string,
     *     reason: string,
     *     returned_by: int,
     *     returned_at: string
     * }
     */
    public function returnDeal(Deal $deal, User $actor, string $reason): array
    {
        return DB::transaction(function () use ($deal, $actor, $reason): array {
            $review = DealReview::query()
                ->where('deal_id', $deal->deal_id)
                ->lockForUpdate()
                ->first();

            $accountingStage = $deal->stages()
                ->where('stage', 'accounting')
                ->lockForUpdate()
                ->firstOrFail();

            if ($accountingStage->status === 'returned'
                || ($review !== null && ($review->approved_at !== null || $review->approved_by !== null || $review->held_at !== null))) {
                abort(409);
            }

            $returnedAt = now();
            $returnedAtIso = $returnedAt->toISOString();

            if ($review !== null) {
                $review->return_reason = $reason;
                $review->validated_by = null;
                $review->validated_at = null;
                $review->approved_by = null;
                $review->approved_at = null;
                $review->save();
            }

            $accountingStage->status = 'returned';
            $accountingStage->save();

            $eventPayload = [
                'reason' => $reason,
                'deal_review_id' => $review?->deal_review_id,
            ];

            StageEvent::create([
                'deal_id' => $deal->deal_id,
                'stage' => 'accounting',
                'event_type' => 'review.returned',
                'actor_user_id' => $actor->getKey(),
                'payload' => $eventPayload,
            ]);

            DB::afterCommit(function () use ($deal, $actor, $eventPayload): void {
                event(new TrackingActionCompleted(
                    $deal,
                    'accounting',
                    $actor,
                    'review.returned',
                    $eventPayload,
                ));
            });

            return [
                'deal_id' => $deal->deal_id,
                'stage' => 'accounting',
                'status' => $accountingStage->status,
                'reason' => $reason,
                'returned_by' => $actor->getKey(),
                'returned_at' => $returnedAtIso,
            ];
        });
    }
}
