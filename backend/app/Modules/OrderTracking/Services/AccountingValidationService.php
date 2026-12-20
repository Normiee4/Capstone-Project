<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealReview;
use App\Models\OrderTracking\StageEvent;
use App\Models\User;
use App\Modules\OrderTracking\Chain\ChainRunner;
use App\Modules\OrderTracking\Chain\CheckWarning;
use App\Modules\OrderTracking\Chain\DealDetails;
use App\Modules\OrderTracking\Chain\UnpaidBalance;
use Illuminate\Support\Facades\DB;

class AccountingValidationService
{
    public function __construct(private readonly UnpaidDealsService $unpaidDeals) {}

    /**
     * @return array{review: array<string, mixed>, warnings: array<int, array{code: string, message: string}>}|array{failure: array{check_name: string, reason: string}}
     */
    public function validate(Deal $deal, User $actor, ?string $remarks): array
    {
        return DB::transaction(function () use ($deal, $actor, $remarks): array {
            $review = DealReview::query()
                ->where('deal_id', $deal->deal_id)
                ->lockForUpdate()
                ->first();

            if ($review !== null
                && ($review->approved_at !== null || $review->approved_by !== null || $review->held_at !== null)) {
                abort(409);
            }

            $items = $deal->items()->get()->map(static fn ($item): array => [
                'product_name' => $item->product_name,
                'quantity' => (int) $item->quantity,
                'unit_price' => (string) $item->unit_price,
            ])->all();

            $chainResult = (new ChainRunner([
                new DealDetails,
                new UnpaidBalance,
            ]))->runWithWarnings([
                'bitrix_client_ref' => $deal->bitrix_client_ref,
                'items' => $items,
                'unpaid_balance_result' => $this->unpaidDeals->forClientOf($deal) !== [],
            ]);

            if ($chainResult->failure !== null) {
                $failure = $chainResult->failure->toArray();
                StageEvent::create([
                    'deal_id' => $deal->deal_id,
                    'stage' => 'accounting',
                    'event_type' => 'check.failed',
                    'actor_user_id' => $actor->getKey(),
                    'payload' => $failure,
                ]);

                DB::afterCommit(function () use ($deal, $actor, $failure): void {
                    event(new TrackingActionCompleted(
                        $deal,
                        'accounting',
                        $actor,
                        'check.failed',
                        $failure,
                    ));
                });

                return ['failure' => $failure];
            }

            $review ??= new DealReview(['service_only' => false]);
            $validatedAt = now();
            $review->fill([
                'deal_id' => $deal->deal_id,
                'remarks' => $remarks,
                'validated_by' => $actor->getKey(),
                'validated_at' => $validatedAt,
                'approved_by' => null,
                'approved_at' => null,
                'return_reason' => null,
            ]);
            $review->save();

            $accountingStage = $deal->stages()
                ->where('stage', 'accounting')
                ->lockForUpdate()
                ->firstOrFail();

            if ($accountingStage->status === 'returned') {
                $accountingStage->status = 'in_progress';
                $accountingStage->save();
            }

            $eventPayload = [
                'deal_review_id' => $review->deal_review_id,
                'validated_by' => $actor->getKey(),
                'validated_at' => $validatedAt->toISOString(),
            ];
            StageEvent::create([
                'deal_id' => $deal->deal_id,
                'stage' => 'accounting',
                'event_type' => 'review.validated',
                'actor_user_id' => $actor->getKey(),
                'payload' => $eventPayload,
            ]);

            DB::afterCommit(function () use ($deal, $actor, $eventPayload): void {
                event(new TrackingActionCompleted(
                    $deal,
                    'accounting',
                    $actor,
                    'review.validated',
                    $eventPayload,
                ));
            });

            $warnings = array_map(
                static fn (CheckWarning $warning): array => [
                    'code' => $warning->checkName,
                    'message' => $warning->reason,
                ],
                $chainResult->warnings,
            );

            return [
                'review' => $review->summary(),
                'warnings' => $warnings,
            ];
        });
    }
}
