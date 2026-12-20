<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\DealStageCompleted;
use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealStage;
use App\Models\OrderTracking\ItemSerial;
use App\Models\OrderTracking\PurchaseOrder;
use App\Models\OrderTracking\PurchaseOrderItem;
use App\Models\OrderTracking\ReceivingReport;
use App\Models\OrderTracking\ReceivingReportItem;
use App\Models\OrderTracking\StageEvent;
use App\Models\User;
use App\Modules\OrderTracking\Chain\ChainRunner;
use App\Modules\OrderTracking\Chain\Completeness;
use App\Modules\OrderTracking\Chain\InventoryQuantity;
use App\Modules\OrderTracking\Chain\ItemOnPo;
use App\Modules\OrderTracking\Chain\NoActiveReport;
use App\Modules\OrderTracking\Chain\PoExists;
use App\Modules\OrderTracking\Chain\PoOpen;
use App\Modules\OrderTracking\Chain\SerialUnique;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    /** The largest amount a decimal(15,2) column can hold, in cents. */
    private const MAX_MONEY_CENTS = 999999999999999;

    public function __construct(private readonly StockService $stockService) {}

    public function lookup(PurchaseOrder $po): array
    {
        $po->loadMissing(['deal', 'items.product', 'supplier']);
        $received = $this->receivedQuantities($po->items);
        $active = ReceivingReport::query()
            ->where('po_id', $po->po_id)
            ->where('status', 'active')
            ->first();

        return [
            'po_id' => (int) $po->po_id,
            'po_number' => $po->po_number,
            'deal_id' => $po->deal_id,
            'deal_number' => $po->deal?->deal_number,
            'source_type' => $po->source_type,
            'supplier_name' => $po->supplier?->name,
            'status' => $po->status,
            'active_report' => $active === null ? null : $this->shape($active),
            'items' => $po->items->map(static fn (PurchaseOrderItem $item): array => [
                'po_item_id' => (int) $item->po_item_id,
                'item_code' => $item->product?->item_code,
                'is_serialized' => (bool) $item->product?->is_serialized,
                'product_name' => $item->description,
                'unit_cost' => $item->unit_cost,
                'quantity_ordered' => (int) $item->quantity_ordered,
                'quantity_received' => $received[$item->po_item_id],
                'quantity_open' => max(0, (int) $item->quantity_ordered - $received[$item->po_item_id]),
            ])->all(),
        ];
    }

    public function forDeal(Deal $deal): array
    {
        return ReceivingReport::query()
            ->with(['items.serials', 'items.purchaseOrderItem', 'purchaseOrder'])
            ->whereHas('purchaseOrder', fn ($po) => $po->where('deal_id', $deal->deal_id))
            ->orderBy('rr_id')
            ->get()
            ->map(fn (ReceivingReport $report): array => $this->shape($report))
            ->all();
    }

    /**
     * Creates a report. It is final at once unless "post" is false.
     */
    public function receive(PurchaseOrder $po, User $actor, array $data): array
    {
        return $this->transact($po, $actor, null, $data['items'], function (
            PurchaseOrder $lockedPo,
            Collection $poItems,
            ?DealStage $stage,
        ) use ($actor, $data): array {
            $report = ReceivingReport::create([
                'rr_number' => 'RR-PENDING-'.Str::uuid(),
                'po_id' => $lockedPo->po_id,
                'status' => 'active',
            ]);
            $report->rr_number = 'RR'.str_pad((string) $report->rr_id, 8, '0', STR_PAD_LEFT);
            $this->saveContents($report, $lockedPo, $poItems, $data);

            if ($data['post'] ?? true) {
                return $this->finalize($report, $lockedPo, $poItems, $stage, $actor);
            }

            $this->record($lockedPo->deal, 'inventory', 'rr.started', $actor, $this->eventPayload($report));

            return $this->actionShape($report, $lockedPo, $stage);
        });
    }

    public function update(ReceivingReport $report, User $actor, array $data): array
    {
        return $this->transact($report->purchaseOrder, $actor, $report, $data['items'], function (
            PurchaseOrder $lockedPo,
            Collection $poItems,
            ?DealStage $stage,
            ReceivingReport $lockedReport,
        ) use ($data): array {
            // Serials go with their item, so the saved ones can be used again.
            $lockedReport->items()->delete();
            $this->saveContents($lockedReport, $lockedPo, $poItems, $data);

            return $this->actionShape($lockedReport, $lockedPo, $stage);
        });
    }

    public function post(ReceivingReport $report, User $actor): array
    {
        return $this->transact($report->purchaseOrder, $actor, $report, null, fn (
            PurchaseOrder $lockedPo,
            Collection $poItems,
            ?DealStage $stage,
            ReceivingReport $lockedReport,
        ): array => $this->finalize($lockedReport, $lockedPo, $poItems, $stage, $actor));
    }

    /**
     * Locks the stage, PO and report, runs every check, then runs $action.
     *
     * @param  list<array<string, mixed>>|null  $items  null checks what the report already holds
     */
    private function transact(
        PurchaseOrder $po,
        User $actor,
        ?ReceivingReport $report,
        ?array $items,
        callable $action,
    ): array {
        // Keep this non-locking deal read outside the transaction so it does not fix
        // the MySQL REPEATABLE READ snapshot before the row locks.
        $deal = $po->deal;

        return DB::transaction(function () use ($po, $actor, $report, $items, $action, $deal): array {
            $stage = $deal?->stages()
                ->where('stage', 'inventory')
                ->lockForUpdate()
                ->firstOrFail();

            if ($stage !== null && ! in_array($stage->status, ['in_progress', 'partial'], true)) {
                // The last report of a deal also closes the stage, so say why it is locked.
                if ($report !== null && $report->status !== 'active') {
                    return $this->notActiveFailure();
                }
                abort(403);
            }

            $lockedPo = PurchaseOrder::query()
                ->where('po_id', $po->po_id)
                ->lockForUpdate()
                ->firstOrFail();
            $lockedPo->setRelation('deal', $deal);
            $poItems = $lockedPo->items()->lockForUpdate()->get()->keyBy('po_item_id');

            $activeReports = ReceivingReport::query()
                ->where('po_id', $po->po_id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->get()
                ->keyBy('rr_id');

            $lockedReport = null;
            if ($report !== null) {
                $lockedReport = $activeReports->pull($report->rr_id);
                if ($lockedReport === null) {
                    return $this->notActiveFailure();
                }
                $items ??= $this->savedItems($lockedReport);
            }

            $received = $this->receivedQuantities($poItems);
            $failure = (new ChainRunner([
                new PoExists,
                new PoOpen,
                new NoActiveReport,
                new ItemOnPo,
                new InventoryQuantity,
                new SerialUnique,
                new Completeness,
            ]))->run([
                'po' => $lockedPo,
                'po_item_ids' => $poItems->keys()->all(),
                'open_quantities' => $poItems->map(static fn (PurchaseOrderItem $item): int => max(
                    0,
                    (int) $item->quantity_ordered - $received[$item->po_item_id],
                ))->all(),
                'has_other_active_report' => $activeReports->isNotEmpty(),
                'rr_id' => $lockedReport?->rr_id,
                'items' => $items,
            ]);

            if ($failure !== null) {
                $this->record($deal, 'inventory', 'check.failed', $actor, $failure->toArray());

                return ['failure' => $failure->toArray()];
            }

            return $action($lockedPo, $poItems, $stage, $lockedReport);
        });
    }

    private function saveContents(
        ReceivingReport $report,
        PurchaseOrder $po,
        Collection $poItems,
        array $data,
    ): void {
        $report->dr_number = $data['dr_number'] ?? null;
        $report->supplier_invoice_number = $data['supplier_invoice_number'] ?? null;
        $report->save();

        foreach ($data['items'] as $index => $item) {
            $quantity = (int) $item['quantity'];
            $unitCost = $item['unit_cost'] ?? $poItems[(int) $item['po_item_id']]->unit_cost;
            $unitCents = (int) round(((float) $unitCost) * 100);

            if ($unitCents * $quantity > self::MAX_MONEY_CENTS) {
                throw ValidationException::withMessages([
                    "items.{$index}.unit_cost" => 'The item total is too large.',
                ]);
            }

            $reportItem = ReceivingReportItem::create([
                'rr_id' => $report->rr_id,
                'po_item_id' => (int) $item['po_item_id'],
                'quantity_received' => $quantity,
                'unit_cost' => $this->money($unitCents),
                'total' => $this->money($unitCents * $quantity),
            ]);

            foreach ($item['serials'] ?? [] as $serialNumber) {
                $serialNumber = trim((string) $serialNumber);
                if ($serialNumber === '') {
                    continue;
                }

                ItemSerial::create([
                    'serial_number' => $serialNumber,
                    'rr_item_id' => $reportItem->rr_item_id,
                    'deal_id' => $po->deal_id,
                    'po_id' => $po->po_id,
                ]);
            }
        }
    }

    /**
     * Makes the report final: updates the PO, the stock and the stage.
     */
    private function finalize(
        ReceivingReport $report,
        PurchaseOrder $po,
        Collection $poItems,
        ?DealStage $stage,
        User $actor,
    ): array {
        // Only final reports count as received, so leave "active" before counting.
        $report->fill([
            'status' => 'partial',
            'posted_by' => $actor->getKey(),
            'posted_at' => now(),
        ])->save();

        $received = $this->receivedQuantities($poItems);
        $poFullyReceived = true;
        foreach ($poItems as $poItem) {
            $poItem->update(['quantity_received' => $received[$poItem->po_item_id]]);
            $poFullyReceived = $poFullyReceived && $poItem->quantity_received >= $poItem->quantity_ordered;
        }

        if ($poFullyReceived) {
            $report->update(['status' => 'posted']);
        }
        $po->status = $poFullyReceived ? 'received' : 'partially_received';
        $po->save();

        $stock = [];
        $mismatches = [];
        foreach ($report->items()->get() as $item) {
            $poItem = $poItems[$item->po_item_id];
            if ($poItem->product_id !== null) {
                $stock[$poItem->product_id] = ($stock[$poItem->product_id] ?? 0) + $item->quantity_received;
            }
            if ($item->unit_cost !== $poItem->unit_cost) {
                $mismatches[] = [
                    'po_item_id' => (int) $item->po_item_id,
                    'po_unit_cost' => $poItem->unit_cost,
                    'received_unit_cost' => $item->unit_cost,
                ];
            }
        }
        $this->stockService->add($stock);

        if ($stage !== null) {
            $this->finishForDeal($report, $po, $stage, $actor, $mismatches);
        }

        return $this->actionShape($report, $po, $stage, $mismatches === [] ? [] : [[
            'code' => 'cost_mismatch',
            'message' => 'The supplier cost differs from the PO for '.count($mismatches)
                .(count($mismatches) === 1 ? ' item.' : ' items.'),
        ]]);
    }

    /**
     * Inventory is done when every active PO of the deal is fully received.
     */
    private function finishForDeal(
        ReceivingReport $report,
        PurchaseOrder $po,
        DealStage $stage,
        User $actor,
        array $mismatches,
    ): void {
        $stageDone = PurchaseOrder::query()
            ->where('deal_id', $stage->deal_id)
            ->whereIn('status', ['generated', 'partially_received', 'received'])
            ->lockForUpdate()
            ->get()
            ->every(static fn (PurchaseOrder $activePo): bool => $activePo->status === 'received');

        $stage->status = $stageDone ? 'done' : 'partial';
        $stage->completed_at = $stageDone ? now() : null;
        $stage->save();

        $payload = $this->eventPayload($report);
        $this->record($po->deal, 'inventory', 'rr.generated', $actor, $payload);

        if ($mismatches !== []) {
            $this->record($po->deal, 'purchasing', 'rr.cost_mismatch', $actor, [
                ...$payload,
                'po_number' => $po->po_number,
                'items' => $mismatches,
            ]);
        }
        if ($stageDone) {
            DB::afterCommit(static function () use ($po, $stage, $actor, $payload): void {
                event(new DealStageCompleted($po->deal, $stage, $actor, 'rr.generated', $payload));
            });
        }
    }

    /**
     * @param  Collection<int, PurchaseOrderItem>  $poItems
     * @return array<int, int> by po_item_id
     */
    private function receivedQuantities(Collection $poItems): array
    {
        $sums = ReceivingReportItem::query()
            ->final()
            ->whereIn('po_item_id', $poItems->pluck('po_item_id'))
            ->groupBy('po_item_id')
            ->selectRaw('po_item_id, sum(quantity_received) as quantity')
            ->pluck('quantity', 'po_item_id');

        return $poItems->mapWithKeys(static fn (PurchaseOrderItem $item): array => [
            (int) $item->po_item_id => (int) ($sums[$item->po_item_id] ?? 0),
        ])->all();
    }

    private function savedItems(ReceivingReport $report): array
    {
        return $report->items()->with('serials')->get()->map(static fn (ReceivingReportItem $item): array => [
            'po_item_id' => $item->po_item_id,
            'quantity' => $item->quantity_received,
            'serials' => $item->serials->pluck('serial_number')->all(),
        ])->all();
    }

    /**
     * Restock POs have no deal, so they leave no history.
     */
    private function record(?Deal $deal, string $stage, string $type, User $actor, array $payload): void
    {
        if ($deal === null) {
            return;
        }

        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => $stage,
            'event_type' => $type,
            'actor_user_id' => $actor->getKey(),
            'payload' => $payload,
        ]);

        DB::afterCommit(static function () use ($deal, $stage, $type, $actor, $payload): void {
            event(new TrackingActionCompleted($deal, $stage, $actor, $type, $payload));
        });
    }

    private function eventPayload(ReceivingReport $report): array
    {
        return [
            'rr_id' => (int) $report->rr_id,
            'rr_number' => $report->rr_number,
            'po_id' => (int) $report->po_id,
        ];
    }

    private function notActiveFailure(): array
    {
        return ['failure' => [
            'check_name' => 'ReportActive',
            'reason' => 'This receiving report is final and cannot be changed.',
        ]];
    }

    private function actionShape(
        ReceivingReport $report,
        PurchaseOrder $po,
        ?DealStage $stage,
        array $warnings = [],
    ): array {
        return [
            ...$this->shape($report),
            'po_status' => $po->status,
            'stages' => $stage === null ? null : ['inventory' => $stage->status],
            'warnings' => $warnings,
        ];
    }

    private function shape(ReceivingReport $report): array
    {
        $report->loadMissing(['items.serials', 'items.purchaseOrderItem', 'purchaseOrder']);

        return [
            'rr_id' => (int) $report->rr_id,
            'rr_number' => $report->rr_number,
            'po_id' => (int) $report->po_id,
            'po_number' => $report->purchaseOrder->po_number,
            'deal_id' => $report->purchaseOrder->deal_id,
            'dr_number' => $report->dr_number,
            'supplier_invoice_number' => $report->supplier_invoice_number,
            'status' => $report->status,
            'posted_by' => $report->posted_by,
            'posted_at' => $report->posted_at?->toISOString(),
            'items' => $report->items->map(static fn (ReceivingReportItem $item): array => [
                'rr_item_id' => (int) $item->rr_item_id,
                'po_item_id' => (int) $item->po_item_id,
                'product_name' => $item->purchaseOrderItem->description,
                'quantity_received' => (int) $item->quantity_received,
                'unit_cost' => $item->unit_cost,
                'total' => $item->total,
                'serials' => $item->serials->pluck('serial_number')->all(),
            ])->all(),
        ];
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
