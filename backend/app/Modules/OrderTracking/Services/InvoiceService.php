<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\DealStageCompleted;
use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealReview;
use App\Models\OrderTracking\PurchaseOrderItem;
use App\Models\OrderTracking\SalesInvoice;
use App\Models\OrderTracking\StageEvent;
use App\Models\User;
use App\Modules\OrderTracking\Chain\AccountingTotalsCalculator;
use App\Modules\OrderTracking\Chain\ChainRunner;
use App\Modules\OrderTracking\Chain\CheckFailure;
use App\Modules\OrderTracking\Chain\DealApproved;
use App\Modules\OrderTracking\Chain\ItemsReceived;
use App\Modules\OrderTracking\Chain\NotInvoiced;
use App\Modules\OrderTracking\Chain\TotalComputation;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    private const COSTED_PO_EXCLUSIONS = ['draft', 'superseded', 'cancelled'];

    public function preview(Deal $deal): array
    {
        $review = $deal->review()->first();
        $hasInvoice = SalesInvoice::query()->where('deal_id', $deal->deal_id)->exists();
        $context = $this->context($deal, $review, $hasInvoice);

        $failure = $this->runChecks($context);

        if ($failure !== null) {
            return ['failure' => $failure->toArray()];
        }

        return $this->previewShape($deal, $review, $context);
    }

    public function issue(Deal $deal, User $actor, array $data): array
    {
        return DB::transaction(function () use ($deal, $actor, $data): array {
            $invoiceStage = $deal->stages()
                ->where('stage', 'invoice')
                ->lockForUpdate()
                ->firstOrFail();
            $deliveryStage = $deal->stages()
                ->where('stage', 'delivery')
                ->lockForUpdate()
                ->firstOrFail();

            $review = DealReview::query()
                ->where('deal_id', $deal->deal_id)
                ->lockForUpdate()
                ->first();

            $hasInvoice = SalesInvoice::query()
                ->where('deal_id', $deal->deal_id)
                ->lockForUpdate()
                ->exists();

            if (! $hasInvoice && ! in_array($invoiceStage->status, ['in_progress', 'partial'], true)) {
                abort(403);
            }

            $context = $this->context($deal, $review, $hasInvoice);

            $failure = $this->runChecks($context);

            if ($failure !== null) {
                return $this->recordFailure($deal, $actor, $failure->toArray());
            }

            $amounts = $this->amounts($deal, $review);
            $siDate = $data['si_date'];

            $invoice = SalesInvoice::create([
                'invoice_number' => $data['invoice_number'],
                'deal_id' => $deal->deal_id,
                'si_date' => $siDate,
                'vat_type_id' => $review->vat_type_id,
                'withholding_2307_rate_id' => $review->withholding_2307_rate_id,
                'gross' => $amounts['gross'],
                'vat_amount' => $amounts['vat_amount'],
                'net' => $amounts['net'],
                'withholding_amount' => $amounts['withholding_amount'],
                'total' => $amounts['total'],
                'gross_profit' => $amounts['gross_profit'],
                'status' => 'issued',
            ]);

            $issuedAt = now();

            $invoiceStage->status = 'done';
            $invoiceStage->completed_at = $issuedAt;
            $invoiceStage->save();

            $deliveryStage->status = 'in_progress';
            $deliveryStage->started_at ??= $issuedAt;
            $deliveryStage->completed_at = null;
            $deliveryStage->save();

            $eventPayload = [
                'invoice_id' => $invoice->invoice_id,
                'invoice_number' => $invoice->invoice_number,
                'si_date' => $siDate,
                'total' => $amounts['total'],
            ];

            StageEvent::create([
                'deal_id' => $deal->deal_id,
                'stage' => 'invoice',
                'event_type' => 'invoice.issued',
                'actor_user_id' => $actor->getKey(),
                'payload' => $eventPayload,
            ]);

            DB::afterCommit(function () use ($deal, $invoiceStage, $actor, $eventPayload): void {
                event(new TrackingActionCompleted(
                    $deal,
                    'invoice',
                    $actor,
                    'invoice.issued',
                    $eventPayload,
                ));
                event(new DealStageCompleted(
                    $deal,
                    $invoiceStage,
                    $actor,
                    'invoice.issued',
                    $eventPayload,
                ));
            });

            $response = $this->previewShape($deal, $review, $context);
            $response['invoice_id'] = $invoice->invoice_id;
            $response['invoice_number'] = $invoice->invoice_number;
            $response['si_date'] = $siDate;
            $response['status'] = $invoice->status;
            $response['stages'] = [
                'invoice' => $invoiceStage->status,
                'delivery' => $deliveryStage->status,
            ];

            return $response;
        });
    }

    private function recordFailure(Deal $deal, User $actor, array $failure): array
    {
        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'invoice',
            'event_type' => 'check.failed',
            'actor_user_id' => $actor->getKey(),
            'payload' => $failure,
        ]);

        DB::afterCommit(function () use ($deal, $actor, $failure): void {
            event(new TrackingActionCompleted(
                $deal,
                'invoice',
                $actor,
                'check.failed',
                $failure,
            ));
        });

        return ['failure' => $failure];
    }

    /**
     * @return array<string, mixed>
     */
    private function context(Deal $deal, ?DealReview $review, bool $hasInvoice): array
    {
        $inventoryStage = $deal->stages()
            ->where('stage', 'inventory')
            ->firstOrFail();

        $items = $deal->items()
            ->orderBy('deal_item_id')
            ->get()
            ->map(static fn ($item): array => [
                'deal_item_id' => (int) $item->deal_item_id,
                'product_name' => $item->product_name,
                'quantity' => (int) $item->quantity,
                'unit_price' => (string) $item->unit_price,
            ])
            ->all();

        return [
            'review' => [
                'approved_at' => $review?->approved_at?->toISOString(),
            ],
            'inventory_status' => $inventoryStage->status,
            'has_invoice' => $hasInvoice,
            'vat_type_id' => $review?->vat_type_id,
            'sale_category' => $review?->sale_category,
            'is_government' => $review?->is_government,
            'subtotal' => $review?->subtotal,
            'vat_amount' => $review?->vat_amount,
            'withholding_amount' => $review?->withholding_amount,
            'total' => $review?->total,
            'items' => $items,
        ];
    }

    private function runChecks(array $context): ?CheckFailure
    {
        return (new ChainRunner([
            new DealApproved,
            new ItemsReceived,
            new NotInvoiced,
            new TotalComputation,
        ]))->run($context);
    }

    /**
     * @return array<string, string>
     */
    private function amounts(Deal $deal, DealReview $review): array
    {
        $grossCents = AccountingTotalsCalculator::moneyToCents((string) $review->subtotal);
        $vatCents = AccountingTotalsCalculator::moneyToCents((string) $review->vat_amount);
        $withholdingCents = AccountingTotalsCalculator::moneyToCents((string) $review->withholding_amount);
        $totalCents = AccountingTotalsCalculator::moneyToCents((string) $review->total);

        if ($grossCents === null || $vatCents === null || $withholdingCents === null || $totalCents === null) {
            abort(422);
        }

        return [
            'gross' => $this->moneyCents($grossCents),
            'vat_amount' => $this->moneyCents($vatCents),
            'net' => $this->moneyCents($grossCents - $vatCents),
            'withholding_amount' => $this->moneyCents($withholdingCents),
            'total' => $this->moneyCents($totalCents),
            'gross_profit' => $this->moneyCents($grossCents - $this->costCents($deal)),
        ];
    }

    private function costCents(Deal $deal): int
    {
        $costCents = 0;

        $poItems = PurchaseOrderItem::query()
            ->whereHas('purchaseOrder', function ($query) use ($deal): void {
                $query->where('deal_id', $deal->deal_id)
                    ->whereNotIn('status', self::COSTED_PO_EXCLUSIONS);
            })
            ->get(['quantity_ordered', 'unit_cost']);

        foreach ($poItems as $poItem) {
            $unitCostCents = AccountingTotalsCalculator::moneyToCents((string) $poItem->unit_cost);

            if ($unitCostCents === null) {
                continue;
            }

            $costCents += $unitCostCents * (int) $poItem->quantity_ordered;
        }

        return $costCents;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function previewShape(Deal $deal, DealReview $review, array $context): array
    {
        $amounts = $this->amounts($deal, $review);
        $items = [];

        foreach ($context['items'] as $item) {
            $lineCents = (AccountingTotalsCalculator::moneyToCents($item['unit_price']) ?? 0)
                * $item['quantity'];

            $items[] = [
                'deal_item_id' => $item['deal_item_id'],
                'product_name' => $item['product_name'],
                'quantity' => $item['quantity'],
                'unit_price' => $this->moneyCents(
                    AccountingTotalsCalculator::moneyToCents($item['unit_price']) ?? 0,
                ),
                'line_total' => $this->moneyCents($lineCents),
            ];
        }

        return [
            'deal_id' => $deal->deal_id,
            'deal_number' => $deal->deal_number,
            'vat_type_id' => $review->vat_type_id,
            'withholding_2307_rate_id' => $review->withholding_2307_rate_id,
            'gross' => $amounts['gross'],
            'vat_amount' => $amounts['vat_amount'],
            'net' => $amounts['net'],
            'withholding_amount' => $amounts['withholding_amount'],
            'total' => $amounts['total'],
            'gross_profit' => $amounts['gross_profit'],
            'items' => $items,
        ];
    }

    private function moneyCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
