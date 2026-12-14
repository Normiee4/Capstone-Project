<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\DealStageCompleted;
use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealReview;
use App\Models\OrderTracking\PurchaseOrder;
use App\Models\OrderTracking\PurchaseOrderItem;
use App\Models\OrderTracking\StageEvent;
use App\Models\User;
use App\Modules\OrderTracking\Chain\ChainRunner;
use App\Modules\OrderTracking\Chain\DuplicatePo;
use App\Modules\OrderTracking\Chain\HasItems;
use App\Modules\OrderTracking\Chain\ItemPrice;
use App\Modules\OrderTracking\Chain\ItemQuantity;
use App\Modules\OrderTracking\Chain\SourceType;
use App\Modules\OrderTracking\Chain\Supplier;
use App\Modules\OrderTracking\Chain\DealApproved;
use Illuminate\Support\Facades\DB;

class PurchaseOrderService
{
    public function index(Deal $deal): array
    {
        return $deal->purchaseOrders()
            ->with(['items', 'deal'])
            ->orderBy('po_id')
            ->get()
            ->map(fn (PurchaseOrder $po): array => $this->previewShape($po))
            ->all();
    }

    public function create(Deal $deal, User $actor, array $data): array
    {
        return DB::transaction(function () use ($deal, $actor, $data): array {
            $review = DealReview::query()
                ->where('deal_id', $deal->deal_id)
                ->lockForUpdate()
                ->first();

            $reviewPayload = [
                'approved_at' => $review?->approved_at?->toISOString(),
            ];

            $dealApprovedFailure = (new ChainRunner([
                new DealApproved(),
            ]))->run([
                'review' => $reviewPayload,
            ]);

            if ($dealApprovedFailure !== null) {
                return $this->recordCreateFailure(
                    $deal,
                    $actor,
                    $dealApprovedFailure->toArray(),
                );
            }

            $purchasingStage = $deal->stages()
                ->where('stage', 'purchasing')
                ->lockForUpdate()
                ->firstOrFail();

            $dealItems = $deal->items()->get()->map(static fn ($item): array => [
                'deal_item_id' => (int) $item->deal_item_id,
                'quantity' => (int) $item->quantity,
            ])->all();

            $generatedDealItemIds = PurchaseOrderItem::query()
                ->whereHas('purchaseOrder', function ($query) use ($deal): void {
                    $query->where('deal_id', $deal->deal_id)
                        ->whereIn('status', ['generated', 'partially_received', 'received']);
                })
                ->distinct()
                ->pluck('deal_item_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if ($purchasingStage->status === 'done') {
                $duplicateFailure = (new ChainRunner([
                    new DuplicatePo(),
                ]))->run([
                    'items' => $data['items'] ?? [],
                    'generated_deal_item_ids' => $generatedDealItemIds,
                ]);

                if ($duplicateFailure !== null) {
                    return $this->recordCreateFailure(
                        $deal,
                        $actor,
                        $duplicateFailure->toArray(),
                    );
                }
            }

            if (!in_array($purchasingStage->status, ['in_progress', 'partial'], true)) {
                abort(403);
            }

            $payload = [
                'deal_items' => $dealItems,
                'items' => $data['items'] ?? [],
                'source_type' => $data['source_type'] ?? null,
                'supplier_name' => $data['supplier_name'] ?? null,
                'generated_deal_item_ids' => $generatedDealItemIds,
            ];

            $failure = (new ChainRunner([
                new HasItems(),
                new ItemQuantity(),
                new SourceType(),
                new Supplier(),
                new ItemPrice(),
                new DuplicatePo(),
            ]))->run($payload);

            if ($failure !== null) {
                return $this->recordCreateFailure(
                    $deal,
                    $actor,
                    $failure->toArray(),
                );
            }

            $po = PurchaseOrder::create([
                'deal_id' => $deal->deal_id,
                'po_number' => $data['po_number'],
                'source_type' => $data['source_type'],
                'supplier_name' => is_string($data['supplier_name'] ?? null)
                    ? trim($data['supplier_name'])
                    : null,
                'payment_term_id' => $data['payment_term_id'] ?? null,
                'status' => 'draft',
                'replaces_po_id' => null,
            ]);

            foreach ($data['items'] as $itemData) {
                $dealItem = $deal->items()
                    ->where('deal_item_id', $itemData['deal_item_id'])
                    ->firstOrFail();

                PurchaseOrderItem::create([
                    'po_id' => $po->po_id,
                    'deal_item_id' => $dealItem->deal_item_id,
                    'product_name' => $dealItem->product_name,
                    'quantity' => (int) $itemData['quantity'],
                    'unit_cost' => $this->money((float) $itemData['unit_cost']),
                ]);
            }

            $eventPayload = [
                'po_id' => $po->po_id,
                'po_number' => $po->po_number,
            ];
            StageEvent::create([
                'deal_id' => $deal->deal_id,
                'stage' => 'purchasing',
                'event_type' => 'po.drafted',
                'actor_user_id' => $actor->getKey(),
                'payload' => $eventPayload,
            ]);

            DB::afterCommit(function () use ($deal, $actor, $eventPayload): void {
                event(new TrackingActionCompleted(
                    $deal,
                    'purchasing',
                    $actor,
                    'po.drafted',
                    $eventPayload,
                ));
            });

            return $this->previewShape($po);
        });
    }

    public function preview(PurchaseOrder $po): array
    {
        return $this->previewShape($po);
    }

    public function generate(PurchaseOrder $po, Deal $deal, User $actor): array
    {
        if ($po->status !== 'draft') {
            return [
                'failure' => [
                    'check_name' => 'PoLocked',
                    'reason' => 'A generated purchase order cannot be changed.',
                ],
            ];
        }

        return DB::transaction(function () use ($po, $deal, $actor): array {
            $lockedPo = PurchaseOrder::query()
                ->where('po_id', $po->po_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPo->status !== 'draft') {
                return [
                    'failure' => [
                        'check_name' => 'PoLocked',
                        'reason' => 'A generated purchase order cannot be changed.',
                    ],
                ];
            }

            $purchasingStage = $deal->stages()
                ->where('stage', 'purchasing')
                ->lockForUpdate()
                ->firstOrFail();

            if (!in_array($purchasingStage->status, ['in_progress', 'partial'], true)) {
                abort(403);
            }

            $poItems = $lockedPo->items()->get()->map(static fn ($item): array => [
                'deal_item_id' => (int) $item->deal_item_id,
            ])->all();

            $generatedDealItemIds = PurchaseOrderItem::query()
                ->whereHas('purchaseOrder', function ($query) use ($deal, $lockedPo): void {
                    $query->where('deal_id', $deal->deal_id)
                        ->whereIn('status', ['generated', 'partially_received', 'received'])
                        ->where('po_id', '!=', $lockedPo->po_id);
                })
                ->distinct()
                ->pluck('deal_item_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $failure = (new ChainRunner([
                new DuplicatePo(),
            ]))->run([
                'items' => $poItems,
                'generated_deal_item_ids' => $generatedDealItemIds,
            ]);

            if ($failure !== null) {
                $failureArray = $failure->toArray();
                StageEvent::create([
                    'deal_id' => $deal->deal_id,
                    'stage' => 'purchasing',
                    'event_type' => 'check.failed',
                    'actor_user_id' => $actor->getKey(),
                    'payload' => $failureArray,
                ]);

                DB::afterCommit(function () use ($deal, $actor, $failureArray): void {
                    event(new TrackingActionCompleted(
                        $deal,
                        'purchasing',
                        $actor,
                        'check.failed',
                        $failureArray,
                    ));
                });

                return ['failure' => $failureArray];
            }

            $generatedAt = now();
            $lockedPo->status = 'generated';
            $lockedPo->save();

            $generatedDealItemIds = PurchaseOrderItem::query()
                ->whereHas('purchaseOrder', function ($query) use ($deal): void {
                    $query->where('deal_id', $deal->deal_id)
                        ->whereIn('status', ['generated', 'partially_received', 'received']);
                })
                ->distinct()
                ->pluck('deal_item_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $dealItemIds = $deal->items()->pluck('deal_item_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $allCovered = count($dealItemIds) > 0
                && count(array_diff($dealItemIds, $generatedDealItemIds)) === 0;

            $purchasingStage->status = $allCovered ? 'done' : 'partial';
            if ($allCovered) {
                $purchasingStage->completed_at = $generatedAt;
            } else {
                $purchasingStage->completed_at = null;
                $purchasingStage->started_at ??= $generatedAt;
            }
            $purchasingStage->save();

            $inventoryStage = $deal->stages()
                ->where('stage', 'inventory')
                ->lockForUpdate()
                ->firstOrFail();
            if ($allCovered) {
                $inventoryStage->status = 'in_progress';
                $inventoryStage->started_at ??= $generatedAt;
                $inventoryStage->save();
            }

            $eventPayload = [
                'po_id' => $lockedPo->po_id,
                'po_number' => $lockedPo->po_number,
            ];
            StageEvent::create([
                'deal_id' => $deal->deal_id,
                'stage' => 'purchasing',
                'event_type' => 'po.generated',
                'actor_user_id' => $actor->getKey(),
                'payload' => $eventPayload,
            ]);

            DB::afterCommit(function () use ($deal, $purchasingStage, $actor, $eventPayload, $allCovered): void {
                event(new TrackingActionCompleted(
                    $deal,
                    'purchasing',
                    $actor,
                    'po.generated',
                    $eventPayload,
                ));
                if ($allCovered) {
                    event(new DealStageCompleted(
                        $deal,
                        $purchasingStage,
                        $actor,
                        'po.generated',
                        $eventPayload,
                    ));
                }
            });

            $response = $this->previewShape($lockedPo);
            $response['stages'] = [
                'purchasing' => $purchasingStage->status,
                'inventory' => $inventoryStage->status,
            ];

            return $response;
        });
    }

    private function recordCreateFailure(Deal $deal, User $actor, array $failure): array
    {
        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'purchasing',
            'event_type' => 'check.failed',
            'actor_user_id' => $actor->getKey(),
            'payload' => $failure,
        ]);

        DB::afterCommit(function () use ($deal, $actor, $failure): void {
            event(new TrackingActionCompleted(
                $deal,
                'purchasing',
                $actor,
                'check.failed',
                $failure,
            ));
        });

        return ['failure' => $failure];
    }

    private function previewShape(PurchaseOrder $po): array
    {
        $po->loadMissing(['items', 'deal']);
        $totalCents = 0;
        $items = [];

        foreach ($po->items as $item) {
            $unitCostCents = (int) round(((float) $item->unit_cost) * 100);
            $lineTotalCents = $unitCostCents * (int) $item->quantity;
            $totalCents += $lineTotalCents;

            $items[] = [
                'po_item_id' => $item->po_item_id,
                'deal_item_id' => $item->deal_item_id,
                'product_name' => $item->product_name,
                'quantity' => (int) $item->quantity,
                'unit_cost' => $this->moneyCents($unitCostCents),
                'line_total' => $this->moneyCents($lineTotalCents),
            ];
        }

        return [
            'po_id' => $po->po_id,
            'po_number' => $po->po_number,
            'deal_id' => $po->deal_id,
            'deal_number' => $po->deal->deal_number,
            'source_type' => $po->source_type,
            'supplier_name' => $po->supplier_name,
            'payment_term_id' => $po->payment_term_id === null ? null : (int) $po->payment_term_id,
            'status' => $po->status,
            'items' => $items,
            'total' => $this->moneyCents($totalCents),
        ];
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    private function moneyCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
