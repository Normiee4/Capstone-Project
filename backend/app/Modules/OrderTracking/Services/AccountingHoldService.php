<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealReview;
use App\Models\OrderTracking\StageEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AccountingHoldService
{
    /**
     * @return array{review: array<string, mixed>}
     */
    public function hold(Deal $deal, User $actor, string $reason): array
    {
        return DB::transaction(function () use ($deal, $actor, $reason): array {
            $review = $this->lockReview($deal);
            $stage = $deal->stages()->where('stage', 'accounting')->lockForUpdate()->firstOrFail();

            abort_if(
                $stage->status !== 'in_progress' || $review?->approved_at !== null || $review?->held_at !== null,
                409,
            );

            $review ??= new DealReview(['deal_id' => $deal->deal_id, 'service_only' => false]);
            $review->fill([
                'hold_reason' => $reason,
                'held_by' => $actor->getKey(),
                'held_at' => now(),
            ])->save();

            $this->record($deal, $actor, 'review.held', [
                'reason' => $reason,
                'deal_review_id' => $review->deal_review_id,
            ]);

            return ['review' => $review->summary()];
        });
    }

    /**
     * @return array{review: array<string, mixed>}
     */
    public function release(Deal $deal, User $actor): array
    {
        return DB::transaction(function () use ($deal, $actor): array {
            $review = $this->lockReview($deal);

            abort_if($review?->held_at === null, 409);

            $review->fill(['hold_reason' => null, 'held_by' => null, 'held_at' => null])->save();

            $this->record($deal, $actor, 'review.released', [
                'deal_review_id' => $review->deal_review_id,
            ]);

            return ['review' => $review->summary()];
        });
    }

    private function lockReview(Deal $deal): ?DealReview
    {
        return DealReview::query()->where('deal_id', $deal->deal_id)->lockForUpdate()->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function record(Deal $deal, User $actor, string $eventType, array $payload): void
    {
        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'accounting',
            'event_type' => $eventType,
            'actor_user_id' => $actor->getKey(),
            'payload' => $payload,
        ]);

        DB::afterCommit(fn () => event(new TrackingActionCompleted(
            $deal,
            'accounting',
            $actor,
            $eventType,
            $payload,
        )));
    }
}
