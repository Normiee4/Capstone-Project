<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealReview;
use App\Models\OrderTracking\StageEvent;
use App\Models\OrderTracking\VatType as VatTypeModel;
use App\Models\User;
use App\Modules\OrderTracking\Chain\AccountingTotalsCalculator;
use App\Modules\OrderTracking\Chain\ChainRunner;
use App\Modules\OrderTracking\Chain\CheckWarning;
use App\Modules\OrderTracking\Chain\DealDetails;
use App\Modules\OrderTracking\Chain\Government;
use App\Modules\OrderTracking\Chain\PaymentMode;
use App\Modules\OrderTracking\Chain\TotalComputation;
use App\Modules\OrderTracking\Chain\UnpaidBalance;
use App\Modules\OrderTracking\Chain\VatType;
use App\Modules\OrderTracking\Chain\Withholding2307;
use Illuminate\Support\Facades\DB;

class AccountingValidationService
{
    /**
     * @param  array<string, mixed>  $selections
     * @return array{review: array<string, mixed>, warnings: array<int, array{code: string, message: string}>}|array{failure: array{check_name: string, reason: string}}
     */
    public function validate(Deal $deal, User $actor, array $selections): array
    {
        return DB::transaction(function () use ($deal, $actor, $selections): array {
            $review = DealReview::query()
                ->where('deal_id', $deal->deal_id)
                ->lockForUpdate()
                ->first();

            if ($review !== null && ($review->approved_at !== null || $review->approved_by !== null)) {
                abort(409);
            }

            $items = $deal->items()->get()->map(static fn ($item): array => [
                'product_name' => $item->product_name,
                'quantity' => (int) $item->quantity,
                'unit_price' => (string) $item->unit_price,
            ])->all();

            $payload = array_merge($selections, [
                'bitrix_client_ref' => $deal->bitrix_client_ref,
                'items' => $items,
                // Open Item 6: the Zentra unpaid-balance source is unresolved.
                'unpaid_balance_result' => false,
            ]);

            $vatType = null;
            $vatTypeId = $selections['vat_type_id'] ?? null;
            if (is_int($vatTypeId) && $vatTypeId > 0) {
                $vatType = VatTypeModel::query()->find($vatTypeId)?->name;
            }

            $calculation = is_string($vatType)
                ? AccountingTotalsCalculator::calculate($payload, $vatType)
                : null;

            $payload['subtotal'] = $this->amount($calculation['gross_cents'] ?? null);
            $payload['vat_amount'] = $this->amount($calculation['vat_cents'] ?? null);
            $payload['withholding_amount'] = $this->amount($calculation['withholding_cents'] ?? null);
            $payload['total'] = $this->amount($calculation['amount_due_cents'] ?? null);

            $chainResult = (new ChainRunner([
                new DealDetails(),
                new UnpaidBalance(),
                new PaymentMode(),
                new VatType(),
                new Withholding2307(),
                new Government(),
                new TotalComputation(),
            ]))->runWithWarnings($payload);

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

            $review ??= new DealReview();
            $validatedAt = now();
            $review->fill([
                'deal_id' => $deal->deal_id,
                'payment_mode_id' => $selections['payment_mode_id'] ?? null,
                'payment_term_id' => $selections['payment_term_id'] ?? null,
                'vat_type_id' => $selections['vat_type_id'] ?? null,
                'sale_category' => $selections['sale_category'] ?? null,
                'is_government' => $selections['is_government'] ?? null,
                'withholding_2307_rate_id' => null,
                'subtotal' => $payload['subtotal'],
                'vat_amount' => $payload['vat_amount'],
                'withholding_amount' => $payload['withholding_amount'],
                'total' => $payload['total'],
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
            $warnings[] = [
                'code' => 'PaymentTerms',
                'message' => 'payment-term check not enforced yet',
            ];

            return [
                'review' => $this->reviewResponse($review),
                'warnings' => $warnings,
            ];
        });
    }

    private function amount(?int $cents): ?string
    {
        if ($cents === null) {
            return null;
        }

        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<string, int|bool|string|null>
     */
    private function reviewResponse(DealReview $review): array
    {
        return [
            'deal_review_id' => (int) $review->deal_review_id,
            'deal_id' => (int) $review->deal_id,
            'payment_mode_id' => (int) $review->payment_mode_id,
            'payment_term_id' => $review->payment_term_id === null ? null : (int) $review->payment_term_id,
            'vat_type_id' => (int) $review->vat_type_id,
            'sale_category' => $review->sale_category,
            'is_government' => (bool) $review->is_government,
            'withholding_2307_rate_id' => $review->withholding_2307_rate_id === null
                ? null
                : (int) $review->withholding_2307_rate_id,
            'subtotal' => (string) $review->subtotal,
            'vat_amount' => (string) $review->vat_amount,
            'withholding_amount' => (string) $review->withholding_amount,
            'total' => (string) $review->total,
            'validated_by' => (int) $review->validated_by,
            'validated_at' => $review->validated_at?->toISOString(),
            'approved_by' => $review->approved_by === null ? null : (int) $review->approved_by,
            'approved_at' => $review->approved_at?->toISOString(),
        ];
    }
}
