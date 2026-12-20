<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\DealStageCompleted;
use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealReview;
use App\Models\OrderTracking\Product;
use App\Models\OrderTracking\PurchaseOrder;
use App\Models\OrderTracking\PurchaseOrderItem;
use App\Models\OrderTracking\StageEvent;
use App\Models\OrderTracking\Supplier;
use App\Models\User;
use App\Modules\OrderTracking\Chain\ChainRunner;
use App\Modules\OrderTracking\Chain\DealApproved;
use App\Modules\OrderTracking\Chain\DuplicatePo;
use App\Modules\OrderTracking\Chain\HasItems;
use App\Modules\OrderTracking\Chain\ItemPrice;
use App\Modules\OrderTracking\Chain\ItemQuantity;
use App\Modules\OrderTracking\Chain\SourceType;
use App\Modules\OrderTracking\Chain\Supplier as SupplierCheck;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseOrderService
{
    /** The largest amount a decimal(15,2) column can hold, in cents. */
    private const MAX_MONEY_CENTS = 999999999999999;

    public function index(Deal $deal): array
    {
        return $deal->purchaseOrders()
            ->with(['items.product', 'deal', 'supplier'])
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
                new DealApproved,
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
                    new DuplicatePo,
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

            if (! in_array($purchasingStage->status, ['in_progress', 'partial'], true)) {
                abort(403);
            }

            $payload = [
                'deal_items' => $dealItems,
                // The ItemQuantity check compares the key "quantity".
                'items' => array_map(
                    static fn (array $item): array => [...$item, 'quantity' => $item['quantity_ordered']],
                    $data['items'] ?? [],
                ),
                'source_type' => $data['source_type'] ?? null,
                'supplier_id' => $data['supplier_id'] ?? null,
                'generated_deal_item_ids' => $generatedDealItemIds,
            ];

            $failure = (new ChainRunner([
                new HasItems,
                new ItemQuantity,
                new SourceType,
                new SupplierCheck,
                new ItemPrice,
                new DuplicatePo,
            ]))->run($payload);

            if ($failure !== null) {
                return $this->recordCreateFailure(
                    $deal,
                    $actor,
                    $failure->toArray(),
                );
            }

            $po = $this->persistDraft($data, $actor, [
                'deal_id' => $deal->deal_id,
                'source_type' => 'customer_order',
                'salesperson_name' => $data['salesperson_name'],
                'deal_remark' => $data['deal_remark'],
            ]);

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

    /**
     * A restock PO has no deal, so it writes no stage history.
     */
    public function createRestock(User $actor, array $data): array
    {
        return DB::transaction(fn (): array => $this->previewShape(
            $this->persistDraft($data, $actor, ['source_type' => 'restock']),
        ));
    }

    /**
     * @param  array{payment_term_id?: int|null, ewt?: bool}  $terms
     */
    public function updateTerms(PurchaseOrder $po, User $actor, array $terms): array
    {
        return DB::transaction(function () use ($po, $actor, $terms): array {
            $lockedPo = PurchaseOrder::query()
                ->where('po_id', $po->po_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPo->status !== 'draft') {
                return $this->lockedFailure();
            }

            $deal = $lockedPo->deal;
            if ($deal !== null) {
                $purchasingStage = $deal->stages()
                    ->where('stage', 'purchasing')
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! in_array($purchasingStage->status, ['in_progress', 'partial'], true)) {
                    abort(403);
                }
            }

            $before = $lockedPo->only(['payment_term_id', 'ewt']);
            $lockedPo->update($terms);

            if ($deal !== null) {
                $eventPayload = [
                    'po_id' => $lockedPo->po_id,
                    'po_number' => $lockedPo->po_number,
                    'before' => $before,
                    'after' => $lockedPo->only(['payment_term_id', 'ewt']),
                ];
                StageEvent::create([
                    'deal_id' => $deal->deal_id,
                    'stage' => 'purchasing',
                    'event_type' => 'po.terms_updated',
                    'actor_user_id' => $actor->getKey(),
                    'payload' => $eventPayload,
                ]);

                DB::afterCommit(function () use ($deal, $actor, $eventPayload): void {
                    event(new TrackingActionCompleted(
                        $deal,
                        'purchasing',
                        $actor,
                        'po.terms_updated',
                        $eventPayload,
                    ));
                });
            }

            return $this->previewShape($lockedPo);
        });
    }

    public function preview(PurchaseOrder $po): array
    {
        return $this->previewShape($po);
    }

    public function generate(PurchaseOrder $po, Deal $deal, User $actor): array
    {
        if ($po->status !== 'draft') {
            return $this->lockedFailure();
        }

        return DB::transaction(function () use ($po, $deal, $actor): array {
            $lockedPo = PurchaseOrder::query()
                ->where('po_id', $po->po_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPo->status !== 'draft') {
                return $this->lockedFailure();
            }

            $purchasingStage = $deal->stages()
                ->where('stage', 'purchasing')
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($purchasingStage->status, ['in_progress', 'partial'], true)) {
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
                new DuplicatePo,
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

    /**
     * A restock PO has no deal items to check and no stage to move.
     */
    public function generateRestock(PurchaseOrder $po): array
    {
        return DB::transaction(function () use ($po): array {
            $lockedPo = PurchaseOrder::query()
                ->where('po_id', $po->po_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPo->status !== 'draft') {
                return $this->lockedFailure();
            }

            $lockedPo->status = 'generated';
            $lockedPo->save();

            return [...$this->previewShape($lockedPo), 'stages' => null];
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

    private function lockedFailure(): array
    {
        return [
            'failure' => [
                'check_name' => 'PoLocked',
                'reason' => 'A generated purchase order cannot be changed.',
            ],
        ];
    }

    /**
     * Terms and EWT come from the supplier unless the request sent them.
     */
    private function persistDraft(array $data, User $actor, array $attributes): PurchaseOrder
    {
        $supplier = Supplier::query()->findOrFail($data['supplier_id']);
        $products = Product::query()
            ->whereIn('product_id', array_column($data['items'], 'product_id'))
            ->get()
            ->keyBy('product_id');

        $rows = [];
        $poTotalCents = 0.0;
        foreach ($data['items'] as $index => $item) {
            $unitCostCents = round(((float) $item['unit_cost']) * 100);
            $quantity = (int) $item['quantity_ordered'];
            $poTotalCents += $unitCostCents * $quantity;

            if ($poTotalCents > self::MAX_MONEY_CENTS) {
                throw ValidationException::withMessages([
                    "items.{$index}.unit_cost" => 'The purchase order total is too large.',
                ]);
            }

            $rows[] = [
                'deal_item_id' => $item['deal_item_id'] ?? null,
                'product_id' => (int) $item['product_id'],
                'description' => $products[(int) $item['product_id']]->description,
                'quantity_ordered' => $quantity,
                'unit_cost' => $this->moneyCents((int) $unitCostCents),
                'total' => $this->moneyCents((int) $unitCostCents * $quantity),
                'quantity_received' => 0,
            ];
        }

        $po = PurchaseOrder::create([
            ...$attributes,
            'po_number' => $data['po_number'],
            'supplier_id' => $supplier->supplier_id,
            'payment_term_id' => array_key_exists('payment_term_id', $data)
                ? $data['payment_term_id']
                : $supplier->default_payment_term_id,
            'ewt' => $data['ewt'] ?? $supplier->default_ewt,
            'request_date' => $data['request_date'] ?? now()->toDateString(),
            'encoded_by' => $actor->getKey(),
            'delivery_days' => $data['delivery_days'] ?? null,
            'ship_to' => $data['ship_to'] ?? config('order_tracking.default_ship_to'),
            'status' => 'draft',
        ]);
        $po->items()->createMany($rows);

        return $po->refresh();
    }

    private function previewShape(PurchaseOrder $po): array
    {
        $po->loadMissing(['items.product', 'deal', 'supplier']);
        $totalCents = 0;
        $items = [];

        foreach ($po->items as $item) {
            $totalCents += (int) round(((float) $item->total) * 100);

            $items[] = [
                'po_item_id' => $item->po_item_id,
                'deal_item_id' => $item->deal_item_id,
                'product_id' => $item->product_id,
                'item_code' => $item->product?->item_code,
                'description' => $item->description,
                'quantity_ordered' => $item->quantity_ordered,
                'unit_cost' => $item->unit_cost,
                'total' => $item->total,
                'quantity_received' => $item->quantity_received,
            ];
        }

        return [
            'po_id' => $po->po_id,
            'po_number' => $po->po_number,
            'deal_id' => $po->deal_id,
            'deal_number' => $po->deal?->deal_number,
            'source_type' => $po->source_type,
            'supplier_id' => $po->supplier_id,
            'supplier_name' => $po->supplier?->name,
            'payment_term_id' => $po->payment_term_id,
            'ewt' => $po->ewt,
            'request_date' => $po->request_date?->toDateString(),
            'encoded_by' => $po->encoded_by,
            'delivery_days' => $po->delivery_days,
            'ship_to' => $po->ship_to,
            'po_paid' => $po->po_paid,
            'salesperson_name' => $po->salesperson_name,
            'deal_remark' => $po->deal_remark,
            'status' => $po->status,
            'items' => $items,
            'total' => $this->moneyCents($totalCents),
        ];
    }

    private function moneyCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
