<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealReview;
use App\Models\OrderTracking\DeliveryReceipt;
use App\Models\OrderTracking\PurchaseOrderItem;
use App\Models\OrderTracking\SalesInvoice;
use App\Models\OrderTracking\StageEvent;
use App\Models\User;
use App\Modules\OrderTracking\Chain\AccountingTotalsCalculator;
use App\Modules\OrderTracking\Chain\ChainRunner;
use App\Modules\OrderTracking\Chain\CheckFailure;
use App\Modules\OrderTracking\Chain\DealApproved;
use App\Modules\OrderTracking\Chain\Government;
use App\Modules\OrderTracking\Chain\ItemsReceived;
use App\Modules\OrderTracking\Chain\NotInvoiced;
use App\Modules\OrderTracking\Chain\PaymentMode;
use App\Modules\OrderTracking\Chain\PaymentTerms;
use App\Modules\OrderTracking\Chain\TotalComputation;
use App\Modules\OrderTracking\Chain\VatType;
use App\Modules\OrderTracking\Chain\VatTypeResolver;
use App\Modules\OrderTracking\Chain\Withholding2307;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    private const COSTED_PO_EXCLUSIONS = ['draft', 'superseded', 'cancelled'];

    /**
     * @param  array<string, mixed>  $selections
     */
    public function preview(Deal $deal, array $selections): array
    {
        $review = $deal->review()->first();
        $hasInvoice = SalesInvoice::query()->where('deal_id', $deal->deal_id)->exists();
        $context = $this->context($deal, $review, $hasInvoice, $selections);

        $failure = $this->runChecks($context);

        if ($failure !== null) {
            return ['failure' => $failure->toArray()];
        }

        return $this->previewShape($deal, $context);
    }

    /**
     * @param  array{document_type: string, invoice_number?: string, si_date: string}  $data
     * @param  array<string, mixed>  $selections
     */
    public function issue(Deal $deal, User $actor, array $data, array $selections): array
    {
        return DB::transaction(function () use ($deal, $actor, $data, $selections): array {
            $invoiceStage = $deal->stages()
                ->where('stage', 'invoice')
                ->lockForUpdate()
                ->firstOrFail();
            $deliveryStage = $deal->stages()
                ->where('stage', 'delivery')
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

            $context = $this->context($deal, $review, $hasInvoice, $selections);

            $failure = $this->runChecks($context);

            if ($failure !== null) {
                return $this->recordFailure($deal, $actor, $failure->toArray());
            }

            $amounts = $this->amounts($deal, $context);
            $siDate = $data['si_date'];
            $documentType = $data['document_type'];
            $invoiceNumber = $documentType === 'wr'
                ? $this->nextWarrantyNumber()
                : $data['invoice_number'];
            $drNumber = $documentType === 'si' ? $this->nextDeliveryReceiptNumber() : null;

            $invoice = SalesInvoice::create([
                'invoice_number' => $invoiceNumber,
                'document_type' => $documentType,
                'deal_id' => $deal->deal_id,
                'si_date' => $siDate,
                ...$this->selections($context),
                // Open Item 30: no rate row exists yet for the computed rate.
                'withholding_2307_rate_id' => null,
                'gross' => $amounts['gross'],
                'vat_amount' => $amounts['vat_amount'],
                'net' => $amounts['net'],
                'withholding_amount' => $amounts['withholding_amount'],
                'total' => $amounts['total'],
                'gross_profit' => $amounts['gross_profit'],
                'status' => 'issued',
            ]);

            if ($drNumber !== null) {
                DeliveryReceipt::create([
                    'dr_number' => $drNumber,
                    'deal_id' => $deal->deal_id,
                    'invoice_id' => $invoice->invoice_id,
                ]);
            }

            // v6.0: Delivery starts when the deal is moved (StageMoveService).
            $invoiceStage->status = 'ready';
            $invoiceStage->save();

            $eventPayload = [
                'invoice_id' => $invoice->invoice_id,
                'invoice_number' => $invoice->invoice_number,
                'si_date' => $siDate,
                'total' => $amounts['total'],
                'document_type' => $documentType,
            ];

            StageEvent::create([
                'deal_id' => $deal->deal_id,
                'stage' => 'invoice',
                'event_type' => 'invoice.issued',
                'actor_user_id' => $actor->getKey(),
                'payload' => $eventPayload,
            ]);

            DB::afterCommit(function () use ($deal, $actor, $eventPayload): void {
                event(new TrackingActionCompleted(
                    $deal,
                    'invoice',
                    $actor,
                    'invoice.issued',
                    $eventPayload,
                ));
            });

            $response = $this->previewShape($deal, $context);
            $response['invoice_id'] = $invoice->invoice_id;
            $response['invoice_number'] = $invoice->invoice_number;
            $response['si_date'] = $siDate;
            $response['status'] = $invoice->status;
            $response['document_type'] = $documentType;
            $response['dr_number'] = $drNumber;
            $response['stages'] = [
                'invoice' => $invoiceStage->status,
                'delivery' => $deliveryStage->status,
            ];

            return $response;
        });
    }

    private function nextDeliveryReceiptNumber(): string
    {
        $highest = DeliveryReceipt::query()
            ->where('dr_number', 'like', 'DR-%')
            ->orderByDesc('dr_number')
            ->lockForUpdate()
            ->value('dr_number');

        return $this->nextNumber('DR-', 7, $highest);
    }

    private function nextWarrantyNumber(): string
    {
        $highest = SalesInvoice::query()
            ->where('document_type', 'wr')
            ->where('invoice_number', 'like', 'WR1-%')
            ->orderByDesc('invoice_number')
            ->lockForUpdate()
            ->value('invoice_number');

        return $this->nextNumber('WR1-', 6, $highest);
    }

    /**
     * The highest number used plus one. The digits are zero-padded to a fixed
     * width, so the highest number also sorts last. Open Item 70 holds the
     * starting numbers.
     */
    private function nextNumber(string $prefix, int $digits, ?string $highest): string
    {
        $used = $highest === null ? 0 : (int) substr($highest, strlen($prefix));
        $next = $used + 1;

        abort_if(strlen((string) $next) > $digits, 422, 'No '.$prefix.' numbers are left.');

        return $prefix.str_pad((string) $next, $digits, '0', STR_PAD_LEFT);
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
     * @param  array<string, mixed>  $selections
     * @return array<string, mixed>
     */
    private function context(Deal $deal, ?DealReview $review, bool $hasInvoice, array $selections): array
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

        $context = [
            'review' => [
                'approved_at' => $review?->approved_at?->toISOString(),
            ],
            'inventory_status' => $inventoryStage->status,
            'has_invoice' => $hasInvoice,
            'items' => $items,
            ...$this->selections($selections),
        ];
        $vatType = VatTypeResolver::resolve($context['vat_type_id']);
        $totals = $vatType === null ? null : AccountingTotalsCalculator::calculate($context, $vatType);

        return [
            ...$context,
            'subtotal' => $this->money($totals['gross_cents'] ?? null),
            'vat_amount' => $this->money($totals['vat_cents'] ?? null),
            'withholding_amount' => $this->money($totals['withholding_cents'] ?? null),
            'total' => $this->money($totals['amount_due_cents'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function selections(array $values): array
    {
        return [
            'payment_mode_id' => $values['payment_mode_id'] ?? null,
            'payment_term_id' => $values['payment_term_id'] ?? null,
            'vat_type_id' => $values['vat_type_id'] ?? null,
            'sale_category' => $values['sale_category'] ?? null,
            'is_government' => $values['is_government'] ?? null,
        ];
    }

    private function runChecks(array $context): ?CheckFailure
    {
        return (new ChainRunner([
            new DealApproved,
            new ItemsReceived,
            new NotInvoiced,
            new PaymentMode,
            new PaymentTerms,
            new VatType,
            new Withholding2307,
            new Government,
            new TotalComputation,
        ]))->run($context);
    }

    /**
     * @param  array<string, mixed>  $context  a context that passed the checks
     * @return array<string, string>
     */
    private function amounts(Deal $deal, array $context): array
    {
        $grossCents = AccountingTotalsCalculator::moneyToCents($context['subtotal']);
        $vatCents = AccountingTotalsCalculator::moneyToCents($context['vat_amount']);

        return [
            'gross' => $context['subtotal'],
            'vat_amount' => $context['vat_amount'],
            'net' => $this->moneyCents($grossCents - $vatCents),
            'withholding_amount' => $context['withholding_amount'],
            'total' => $context['total'],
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
    private function previewShape(Deal $deal, array $context): array
    {
        $amounts = $this->amounts($deal, $context);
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
            ...$this->selections($context),
            'withholding_2307_rate_id' => null,
            'gross' => $amounts['gross'],
            'vat_amount' => $amounts['vat_amount'],
            'net' => $amounts['net'],
            'withholding_amount' => $amounts['withholding_amount'],
            'total' => $amounts['total'],
            'gross_profit' => $amounts['gross_profit'],
            'items' => $items,
        ];
    }

    private function money(?int $cents): ?string
    {
        return $cents === null ? null : $this->moneyCents($cents);
    }

    private function moneyCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
