<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\DealStageCompleted;
use App\Events\TrackingActionCompleted;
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
use App\Modules\OrderTracking\Chain\PoExists;
use App\Modules\OrderTracking\Chain\PoOpen;
use App\Modules\OrderTracking\Chain\SerialUnique;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InventoryService
{
    public function lookup(PurchaseOrder $po): array
    {
        $po->loadMissing(['deal', 'items', 'supplier']);

        $items = [];
        foreach ($po->items as $item) {
            $quantityReceived = (int) ReceivingReportItem::query()
                ->where('po_item_id', $item->po_item_id)
                ->sum('quantity_received');

            $items[] = [
                'po_item_id' => (int) $item->po_item_id,
                'product_name' => $item->description,
                'quantity_ordered' => (int) $item->quantity_ordered,
                'quantity_received' => $quantityReceived,
                'quantity_open' => max(0, (int) $item->quantity_ordered - $quantityReceived),
            ];
        }

        return [
            'po_id' => (int) $po->po_id,
            'po_number' => $po->po_number,
            'deal_id' => (int) $po->deal_id,
            'deal_number' => $po->deal->deal_number,
            'source_type' => $po->source_type,
            'supplier_name' => $po->supplier?->name,
            'status' => $po->status,
            'items' => $items,
        ];
    }

    public function receive(PurchaseOrder $po, User $actor, array $data): array
    {
        // Keep this non-locking deal read outside the transaction so it does not fix
        // the MySQL REPEATABLE READ snapshot before the row locks.
        $deal = $po->deal()->firstOrFail();

        return DB::transaction(function () use ($po, $actor, $data, $deal): array {
            $inventoryStage = $deal->stages()
                ->where('stage', 'inventory')
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($inventoryStage->status, ['in_progress', 'partial'], true)) {
                abort(403);
            }

            $lockedPo = PurchaseOrder::query()
                ->where('po_id', $po->po_id)
                ->lockForUpdate()
                ->firstOrFail();

            $poItems = $lockedPo->items()->lockForUpdate()->get();
            $poItemIds = $poItems->pluck('po_item_id')->map(static fn ($id): int => (int) $id)->all();

            $openQuantities = [];
            foreach ($poItems as $poItem) {
                $quantityReceived = (int) ReceivingReportItem::query()
                    ->where('po_item_id', $poItem->po_item_id)
                    ->sum('quantity_received');
                $openQuantities[(int) $poItem->po_item_id] =
                    max(0, (int) $poItem->quantity_ordered - $quantityReceived);
            }

            $failure = (new ChainRunner([
                new PoExists,
                new PoOpen,
                new ItemOnPo,
                new InventoryQuantity,
                new SerialUnique,
                new Completeness,
            ]))->run([
                'po' => $lockedPo,
                'po_item_ids' => $poItemIds,
                'open_quantities' => $openQuantities,
                'items' => $data['items'],
            ]);

            if ($failure !== null) {
                $failureArray = $failure->toArray();
                StageEvent::create([
                    'deal_id' => $deal->deal_id,
                    'stage' => 'inventory',
                    'event_type' => 'check.failed',
                    'actor_user_id' => $actor->getKey(),
                    'payload' => $failureArray,
                ]);

                DB::afterCommit(function () use ($deal, $actor, $failureArray): void {
                    event(new TrackingActionCompleted(
                        $deal,
                        'inventory',
                        $actor,
                        'check.failed',
                        $failureArray,
                    ));
                });

                return ['failure' => $failureArray];
            }

            $temporaryNumber = 'RR-PENDING-'.Str::uuid();
            $report = ReceivingReport::create([
                'rr_number' => $temporaryNumber,
                'po_id' => $lockedPo->po_id,
                'dr_number' => $data['dr_number'] ?? null,
                'status' => 'partial',
            ]);

            $report->rr_number = 'RR'.str_pad((string) $report->rr_id, 8, '0', STR_PAD_LEFT);
            $report->save();

            $responseItems = [];
            $poFullyReceived = true;

            foreach ($data['items'] as $receivedItem) {
                $poItemId = (int) $receivedItem['po_item_id'];
                $quantity = (int) $receivedItem['quantity'];

                $poItem = $poItems->first(
                    static fn (PurchaseOrderItem $item): bool => (int) $item->po_item_id === $poItemId,
                );

                $reportItem = ReceivingReportItem::create([
                    'rr_id' => $report->rr_id,
                    'po_item_id' => $poItemId,
                    'quantity_received' => $quantity,
                ]);

                $serialNumbers = [];
                foreach (($receivedItem['serials'] ?? []) as $serialNumber) {
                    $serialNumber = trim((string) $serialNumber);
                    if ($serialNumber === '') {
                        continue;
                    }

                    ItemSerial::create([
                        'serial_number' => $serialNumber,
                        'rr_item_id' => $reportItem->rr_item_id,
                        'deal_id' => $deal->deal_id,
                        'po_id' => $lockedPo->po_id,
                    ]);
                    $serialNumbers[] = $serialNumber;
                }

                $quantityReceived = (int) ReceivingReportItem::query()
                    ->where('po_item_id', $poItemId)
                    ->sum('quantity_received');
                $poItem->update(['quantity_received' => $quantityReceived]);
                if ($quantityReceived < $poItem->quantity_ordered) {
                    $poFullyReceived = false;
                }

                $responseItems[] = [
                    'rr_item_id' => (int) $reportItem->rr_item_id,
                    'po_item_id' => (int) $reportItem->po_item_id,
                    'product_name' => $poItem->description,
                    'quantity_received' => (int) $reportItem->quantity_received,
                    'serials' => $serialNumbers,
                ];
            }

            $report->status = $poFullyReceived ? 'complete' : 'partial';
            $report->save();

            $lockedPo->status = $poFullyReceived ? 'received' : 'partially_received';
            $lockedPo->save();

            $activePos = PurchaseOrder::query()
                ->where('deal_id', $deal->deal_id)
                ->whereIn('status', ['generated', 'partially_received', 'received'])
                ->lockForUpdate()
                ->get();

            $inventoryComplete = $activePos->isNotEmpty()
                && $activePos->every(static fn (PurchaseOrder $activePo): bool => $activePo->status === 'received');

            $completedAt = now();
            if ($inventoryComplete) {
                $inventoryStage->status = 'done';
                $inventoryStage->completed_at = $completedAt;
            } else {
                $inventoryStage->status = 'partial';
                $inventoryStage->completed_at = null;
            }
            $inventoryStage->save();

            $eventPayload = [
                'rr_id' => (int) $report->rr_id,
                'rr_number' => $report->rr_number,
                'po_id' => (int) $lockedPo->po_id,
            ];
            StageEvent::create([
                'deal_id' => $deal->deal_id,
                'stage' => 'inventory',
                'event_type' => 'rr.generated',
                'actor_user_id' => $actor->getKey(),
                'payload' => $eventPayload,
            ]);

            DB::afterCommit(function () use ($deal, $inventoryStage, $actor, $eventPayload, $inventoryComplete): void {
                event(new TrackingActionCompleted(
                    $deal,
                    'inventory',
                    $actor,
                    'rr.generated',
                    $eventPayload,
                ));
                if ($inventoryComplete) {
                    event(new DealStageCompleted(
                        $deal,
                        $inventoryStage,
                        $actor,
                        'rr.generated',
                        $eventPayload,
                    ));
                }
            });

            return [
                'rr_id' => (int) $report->rr_id,
                'rr_number' => $report->rr_number,
                'po_id' => (int) $lockedPo->po_id,
                'po_number' => $lockedPo->po_number,
                'deal_id' => (int) $deal->deal_id,
                'dr_number' => $report->dr_number,
                'status' => $report->status,
                'items' => $responseItems,
                'po_status' => $lockedPo->status,
                'stages' => [
                    'inventory' => $inventoryStage->status,
                ],
            ];
        });
    }
}
