<?php

namespace Tests\Feature\OrderTracking;

use App\Events\DealStageCompleted;
use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\StageAssignment;
use App\Models\OrderTracking\StageEvent;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\OrderTrackingLookupSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InventoryStageTest extends TestCase
{
    use CreatesCatalog;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);
    }

    public function test_ac97_lookup_returns_active_pos_without_costs_or_history(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();
        $deal = $this->deal('in_progress');
        $item = $this->dealItem($deal);
        $generated = $this->directPo($deal, 'generated', $item);
        $partial = $this->directPo($deal, 'partially_received', $item);
        $this->recordReceipt($partial, 1);

        foreach ([$generated, $partial] as $po) {
            $beforeEvents = StageEvent::query()->where('deal_id', $deal->deal_id)->count();
            $response = $this->actingAs($actor, 'sanctum')
                ->getJson("/api/v1/order-tracking/purchase-orders/lookup/{$po->po_number}")
                ->assertOk();

            $this->assertSame(
                ['po_id', 'po_number', 'deal_id', 'deal_number', 'source_type', 'supplier_name', 'status', 'items'],
                array_keys($response->json()),
            );
            $this->assertSame(
                ['po_item_id', 'product_name', 'quantity_ordered', 'quantity_received', 'quantity_open'],
                array_keys($response->json('items.0')),
            );
            $this->assertArrayNotHasKey('unit_cost', $response->json('items.0'));
            $this->assertSame($po->status, $response->json('status'));
            $expectedReceived = $po->po_id === $partial->po_id ? 1 : 0;
            $this->assertSame($item->quantity, $response->json('items.0.quantity_ordered'));
            $this->assertSame($expectedReceived, $response->json('items.0.quantity_received'));
            $this->assertSame($item->quantity - $expectedReceived, $response->json('items.0.quantity_open'));
            $this->assertSame($beforeEvents, StageEvent::query()->where('deal_id', $deal->deal_id)->count());
        }
    }

    public function test_ac98_received_lookup_succeeds_when_inventory_is_not_active(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();
        $deal = $this->deal('done');
        $item = $this->dealItem($deal);
        $po = $this->directPo($deal, 'received', $item);
        $this->recordReceipt($po, $item->quantity);

        $response = $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/order-tracking/purchase-orders/lookup/{$po->po_number}")
            ->assertOk();

        $this->assertSame($item->quantity, $response->json('items.0.quantity_ordered'));
        $this->assertSame($item->quantity, $response->json('items.0.quantity_received'));
        $this->assertSame(0, $response->json('items.0.quantity_open'));
        $this->assertSame(0, StageEvent::query()->where('deal_id', $deal->deal_id)->count());
    }

    public function test_ac99_unknown_lookup_and_receive_return_po_exists_without_history_or_events(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();

        $trackingCount = 0;
        $baseline = DB::transactionLevel();
        Event::listen(TrackingActionCompleted::class, function () use (&$trackingCount): void {
            $trackingCount++;
        });

        $unknownNumber = 'UNKNOWN-'.uniqid();
        $lookup = $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/order-tracking/purchase-orders/lookup/{$unknownNumber}")
            ->assertUnprocessable();
        $receive = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/v1/order-tracking/receiving-reports', [
                'po_number' => $unknownNumber,
                'items' => [['po_item_id' => 1, 'quantity' => 1]],
            ])
            ->assertUnprocessable();

        $this->assertSame('PoExists', $lookup->json('check_name'));
        $this->assertSame(['check_name', 'reason'], array_keys($lookup->json()));
        $this->assertSame('PoExists', $receive->json('check_name'));
        $this->assertSame(['check_name', 'reason'], array_keys($receive->json()));
        $this->assertSame(0, StageEvent::count());
        $this->assertSame(0, $trackingCount);
        $this->assertSame($baseline, DB::transactionLevel());
    }

    public function test_ac100_draft_po_lookup_and_receive_return_po_exists(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();
        $deal = $this->deal('in_progress');
        $item = $this->dealItem($deal);
        $po = $this->directPo($deal, 'draft', $item);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/order-tracking/purchase-orders/lookup/{$po->po_number}")
            ->assertUnprocessable()
            ->assertJsonPath('check_name', 'PoExists');

        $before = $this->receivingSnapshot($deal, $po);
        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/v1/order-tracking/receiving-reports', [
                'po_number' => $po->po_number,
                'items' => [['po_item_id' => $po->items()->value('po_item_id'), 'quantity' => 1]],
            ])
            ->assertUnprocessable();

        $this->assertSame('PoExists', $response->json('check_name'));
        $this->assertSame(1, $this->failedCheckCount($deal, 'PoExists'));
        $this->assertEquals($before, $this->receivingSnapshot($deal, $po));
    }

    public function test_ac101_superseded_and_cancelled_pos_return_po_open(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();

        foreach (['superseded', 'cancelled'] as $status) {
            $deal = $this->deal('in_progress');
            $item = $this->dealItem($deal);
            $po = $this->directPo($deal, $status, $item);

            $this->actingAs($actor, 'sanctum')
                ->getJson("/api/v1/order-tracking/purchase-orders/lookup/{$po->po_number}")
                ->assertUnprocessable()
                ->assertJsonPath('check_name', 'PoOpen');

            $before = $this->receivingSnapshot($deal, $po);
            $response = $this->actingAs($actor, 'sanctum')
                ->postJson('/api/v1/order-tracking/receiving-reports', [
                    'po_number' => $po->po_number,
                    'items' => [['po_item_id' => $po->items()->value('po_item_id'), 'quantity' => 1]],
                ])
                ->assertUnprocessable();

            $this->assertSame('PoOpen', $response->json('check_name'));
            $this->assertSame(1, $this->failedCheckCount($deal, 'PoOpen'));
            $this->assertEquals($before, $this->receivingSnapshot($deal, $po));
        }
    }

    public function test_ac102_missing_non_numeric_and_decimal_quantity_use_default_structural_validation(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();
        $deal = $this->deal('in_progress');
        $item = $this->dealItem($deal);
        $po = $this->directPo($deal, 'generated', $item);
        $poItemId = $po->items()->value('po_item_id');
        $before = $this->receivingSnapshot($deal, $po);

        foreach ([
            ['po_item_id' => $poItemId],
            ['po_item_id' => $poItemId, 'quantity' => 'four'],
            ['po_item_id' => $poItemId, 'quantity' => 1.5],
        ] as $receivedItem) {
            $response = $this->actingAs($actor, 'sanctum')
                ->postJson('/api/v1/order-tracking/receiving-reports', [
                    'po_number' => $po->po_number,
                    'items' => [$receivedItem],
                ])
                ->assertUnprocessable();

            $this->assertArrayHasKey('items.0.quantity', $response->json('errors'));
        }

        $this->assertSame(0, $this->failedCheckCount($deal, 'Quantity'));
        $this->assertEquals($before, $this->receivingSnapshot($deal, $po));
    }

    public function test_ac103_receive_accepts_numeric_string_quantity(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();
        $deal = $this->deal('in_progress');
        $item = $this->dealItem($deal, 2);
        $po = $this->directPo($deal, 'generated', $item);
        $poItemId = $po->items()->value('po_item_id');

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/v1/order-tracking/receiving-reports', [
                'po_number' => $po->po_number,
                'items' => [['po_item_id' => $poItemId, 'quantity' => '2']],
            ])
            ->assertCreated();

        $this->assertSame(2, $response->json('items.0.quantity_received'));
        $this->assertSame(2, (int) DB::table('receiving_report_items')
            ->where('po_item_id', $poItemId)
            ->value('quantity_received'));
    }

    public function test_ac103_quantity_check_rejects_invalid_and_duplicate_items(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();
        $deal = $this->deal('in_progress');
        $item = $this->dealItem($deal, 10);
        $po = $this->directPo($deal, 'generated', $item);
        $poItemId = $po->items()->value('po_item_id');
        $baseline = DB::transactionLevel();
        $trackingEvents = [];
        Event::listen(TrackingActionCompleted::class, function (TrackingActionCompleted $event) use (&$trackingEvents, $baseline): void {
            $trackingEvents[] = [
                'transactionLevel' => DB::transactionLevel(),
                'baseline' => $baseline,
                'stage' => $event->stage,
                'eventType' => $event->eventType,
            ];
        });

        foreach ([0, -1, 11] as $quantity) {
            $before = $this->receivingSnapshot($deal, $po);
            $trackingEvents = [];

            $response = $this->actingAs($actor, 'sanctum')
                ->postJson('/api/v1/order-tracking/receiving-reports', [
                    'po_number' => $po->po_number,
                    'items' => [['po_item_id' => $poItemId, 'quantity' => $quantity]],
                ])
                ->assertUnprocessable();

            $this->assertSame('Quantity', $response->json('check_name'));
            $this->assertSame(['check_name', 'reason'], array_keys($response->json()));
            $this->assertEquals($before, $this->receivingSnapshot($deal, $po));
            $this->assertCount(1, $trackingEvents);
            $this->assertSame($baseline, $trackingEvents[0]['transactionLevel']);
            $this->assertSame('inventory', $trackingEvents[0]['stage']);
            $this->assertSame('check.failed', $trackingEvents[0]['eventType']);
        }

        $before = $this->receivingSnapshot($deal, $po);
        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/v1/order-tracking/receiving-reports', [
                'po_number' => $po->po_number,
                'items' => [
                    ['po_item_id' => $poItemId, 'quantity' => 1],
                    ['po_item_id' => $poItemId, 'quantity' => 1],
                ],
            ])
            ->assertUnprocessable();

        $this->assertSame('Quantity', $response->json('check_name'));
        $this->assertEquals($before, $this->receivingSnapshot($deal, $po));
    }

    public function test_receive_does_not_read_the_deal_before_row_locks(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();
        $deal = $this->deal('in_progress');
        $item = $this->dealItem($deal, 2);
        $po = $this->directPo($deal, 'generated', $item);
        $poItemId = $po->items()->value('po_item_id');
        $baseline = DB::transactionLevel();
        $transactionQueries = [];

        DB::listen(function ($query) use (&$transactionQueries, $baseline): void {
            if (DB::transactionLevel() > $baseline) {
                $transactionQueries[] = strtolower($query->sql);
            }
        });

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/v1/order-tracking/receiving-reports', [
                'po_number' => $po->po_number,
                'items' => [['po_item_id' => $poItemId, 'quantity' => 1]],
            ])
            ->assertCreated();

        $this->assertNotEmpty($transactionQueries);
        $firstQuery = $transactionQueries[0];
        $this->assertStringContainsString('deal_stages', $firstQuery);
        $this->assertSame(
            0,
            preg_match('/\b(?:from|join)\s+[`"\[]?deals\b/i', $firstQuery),
            "The first transaction query must not read deals: {$firstQuery}",
        );
    }

    public function test_ac104_item_must_belong_to_resolved_po(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();
        $deal = $this->deal('in_progress');
        $item = $this->dealItem($deal);
        $po = $this->directPo($deal, 'generated', $item);

        $otherDeal = $this->deal('in_progress');
        $otherItem = $this->dealItem($otherDeal);
        $otherPo = $this->directPo($otherDeal, 'generated', $otherItem);
        $before = $this->receivingSnapshot($deal, $po);

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/v1/order-tracking/receiving-reports', [
                'po_number' => $po->po_number,
                'items' => [[
                    'po_item_id' => $otherPo->items()->value('po_item_id'),
                    'quantity' => 1,
                ]],
            ])
            ->assertUnprocessable();

        $this->assertSame('ItemOnPo', $response->json('check_name'));
        $this->assertSame(1, $this->failedCheckCount($deal, 'ItemOnPo'));
        $this->assertEquals($before, $this->receivingSnapshot($deal, $po));
    }

    public function test_ac105_serial_unique_rejects_duplicates_existing_and_over_quantity(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();
        $deal = $this->deal('in_progress');
        $item = $this->dealItem($deal, 2);
        $po = $this->directPo($deal, 'generated', $item);
        $poItemId = $po->items()->value('po_item_id');
        $duplicateBefore = $this->receivingSnapshot($deal, $po);

        $duplicate = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/v1/order-tracking/receiving-reports', [
                'po_number' => $po->po_number,
                'items' => [['po_item_id' => $poItemId, 'quantity' => 2, 'serials' => ['SER-1', 'SER-1']]],
            ])
            ->assertUnprocessable();
        $this->assertEquals($duplicateBefore, $this->receivingSnapshot($deal, $po));

        $rrItemId = $this->recordReceipt($po, 1);
        DB::table('item_serials')->insert([
            'serial_number' => 'SER-EXISTING',
            'rr_item_id' => $rrItemId,
            'deal_id' => $deal->deal_id,
            'po_id' => $po->po_id,
        ]);
        $existingBefore = $this->receivingSnapshot($deal, $po);
        $existing = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/v1/order-tracking/receiving-reports', [
                'po_number' => $po->po_number,
                'items' => [['po_item_id' => $poItemId, 'quantity' => 1, 'serials' => ['SER-EXISTING']]],
            ])
            ->assertUnprocessable();
        $this->assertEquals($existingBefore, $this->receivingSnapshot($deal, $po));

        $overQuantityBefore = $this->receivingSnapshot($deal, $po);
        $overQuantity = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/v1/order-tracking/receiving-reports', [
                'po_number' => $po->po_number,
                'items' => [['po_item_id' => $poItemId, 'quantity' => 1, 'serials' => ['SER-A', 'SER-B']]],
            ])
            ->assertUnprocessable();
        $this->assertEquals($overQuantityBefore, $this->receivingSnapshot($deal, $po));

        $this->assertSame('SerialUnique', $duplicate->json('check_name'));
        $this->assertSame('SerialUnique', $existing->json('check_name'));
        $this->assertSame('SerialUnique', $overQuantity->json('check_name'));
    }

    public function test_ac106_partial_receipt_updates_partial_states_and_dispatches_after_commit(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();
        $deal = $this->deal('in_progress');
        $item = $this->dealItem($deal, 10);
        $po = $this->directPo($deal, 'generated', $item);
        $poItemId = $po->items()->value('po_item_id');
        $baseline = DB::transactionLevel();
        $dispatched = [];

        Event::listen(TrackingActionCompleted::class, function (TrackingActionCompleted $event) use (&$dispatched): void {
            $dispatched[] = [
                'transactionLevel' => DB::transactionLevel(),
                'dealId' => $event->deal?->deal_id,
                'stage' => $event->stage,
                'actorId' => $event->actor?->id,
                'eventType' => $event->eventType,
                'payload' => $event->payload,
            ];
        });

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/v1/order-tracking/receiving-reports', [
                'po_number' => $po->po_number,
                'dr_number' => 'DR-106',
                'items' => [['po_item_id' => $poItemId, 'quantity' => 4, 'serials' => ['SER-106']]],
            ])
            ->assertCreated();

        $this->assertSame('partial', $response->json('status'));
        $this->assertSame('DR-106', $response->json('dr_number'));
        $this->assertSame('partially_received', $response->json('po_status'));
        $this->assertSame('partial', $response->json('stages.inventory'));
        $this->assertSame('partially_received', DB::table('purchase_orders')->where('po_id', $po->po_id)->value('status'));
        $this->assertSame('partial', $deal->stages()->where('stage', 'inventory')->value('status'));
        $this->assertNull($deal->stages()->where('stage', 'inventory')->value('completed_at'));
        $this->assertSame(1, StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'inventory')
            ->where('event_type', 'rr.generated')
            ->count());
        $this->assertCount(1, $dispatched);
        $this->assertSame($baseline, $dispatched[0]['transactionLevel']);
        $this->assertSame($deal->deal_id, $dispatched[0]['dealId']);
        $this->assertSame('inventory', $dispatched[0]['stage']);
        $this->assertSame($actor->id, $dispatched[0]['actorId']);
        $this->assertSame('rr.generated', $dispatched[0]['eventType']);
    }

    public function test_ac107_final_receipt_completes_po_inventory_and_events_after_commit(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();
        $deal = $this->deal('partial');
        $item = $this->dealItem($deal, 4);
        $po = $this->directPo($deal, 'partially_received', $item);
        $this->recordReceipt($po, 1);
        $poItemId = $po->items()->value('po_item_id');
        $baseline = DB::transactionLevel();
        $tracking = [];
        $stageCompleted = [];

        Event::listen(TrackingActionCompleted::class, function (TrackingActionCompleted $event) use (&$tracking, $baseline): void {
            $tracking[] = [
                'transactionLevel' => DB::transactionLevel(),
                'baseline' => $baseline,
                'dealId' => $event->deal?->deal_id,
                'stage' => $event->stage,
                'actorId' => $event->actor?->id,
                'eventType' => $event->eventType,
            ];
        });
        Event::listen(DealStageCompleted::class, function (DealStageCompleted $event) use (&$stageCompleted, $baseline): void {
            $stageCompleted[] = [
                'transactionLevel' => DB::transactionLevel(),
                'baseline' => $baseline,
                'dealId' => $event->deal->deal_id,
                'stage' => $event->stage->stage,
                'actorId' => $event->actor?->id,
                'eventType' => $event->eventType,
            ];
        });

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/v1/order-tracking/receiving-reports', [
                'po_number' => $po->po_number,
                'dr_number' => null,
                'items' => [['po_item_id' => $poItemId, 'quantity' => 3]],
            ])
            ->assertCreated();

        $this->assertSame('complete', $response->json('status'));
        $this->assertSame('received', $response->json('po_status'));
        $this->assertSame('done', $response->json('stages.inventory'));
        $this->assertSame('received', DB::table('purchase_orders')->where('po_id', $po->po_id)->value('status'));
        $this->assertSame('done', $deal->stages()->where('stage', 'inventory')->value('status'));
        $this->assertNotNull($deal->stages()->where('stage', 'inventory')->value('completed_at'));
        $this->assertCount(1, $tracking);
        $this->assertSame($baseline, $tracking[0]['transactionLevel']);
        $this->assertSame($baseline, $tracking[0]['baseline']);
        $this->assertSame('rr.generated', $tracking[0]['eventType']);
        $this->assertCount(1, $stageCompleted);
        $this->assertSame($baseline, $stageCompleted[0]['transactionLevel']);
        $this->assertSame($baseline, $stageCompleted[0]['baseline']);
        $this->assertSame('inventory', $stageCompleted[0]['stage']);
        $this->assertSame('rr.generated', $stageCompleted[0]['eventType']);
    }

    public function test_ac108_other_active_po_keeps_inventory_partial(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();
        $deal = $this->deal('in_progress');
        $firstItem = $this->dealItem($deal, 2, 'First');
        $secondItem = $this->dealItem($deal, 2, 'Second');
        $firstPo = $this->directPo($deal, 'generated', $firstItem);
        $secondPo = $this->directPo($deal, 'generated', $secondItem);
        $firstPoItemId = $firstPo->items()->value('po_item_id');

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/v1/order-tracking/receiving-reports', [
                'po_number' => $firstPo->po_number,
                'items' => [['po_item_id' => $firstPoItemId, 'quantity' => 2]],
            ])
            ->assertCreated();

        $this->assertSame('partial', $response->json('stages.inventory'));
        $this->assertSame('partial', $deal->stages()->where('stage', 'inventory')->value('status'));
        $this->assertNull($deal->stages()->where('stage', 'inventory')->value('completed_at'));
        $this->assertSame('received', DB::table('purchase_orders')->where('po_id', $firstPo->po_id)->value('status'));
        $this->assertSame('generated', DB::table('purchase_orders')->where('po_id', $secondPo->po_id)->value('status'));
        $this->assertSame('not_started', $deal->stages()->where('stage', 'technical')->value('status'));
        $this->assertSame('not_started', $deal->stages()->where('stage', 'invoice')->value('status'));
    }

    public function test_ac109_inventory_completion_dispatches_rr_and_stage_events_after_commit(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();
        $deal = $this->deal('in_progress');
        $item = $this->dealItem($deal, 1);
        $po = $this->directPo($deal, 'generated', $item);
        $poItemId = $po->items()->value('po_item_id');
        $baseline = DB::transactionLevel();
        $trackingCount = 0;
        $stageCount = 0;

        Event::listen(TrackingActionCompleted::class, function () use (&$trackingCount, $baseline): void {
            $this->assertSame($baseline, DB::transactionLevel());
            $trackingCount++;
        });
        Event::listen(DealStageCompleted::class, function () use (&$stageCount, $baseline): void {
            $this->assertSame($baseline, DB::transactionLevel());
            $stageCount++;
        });

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/v1/order-tracking/receiving-reports', [
                'po_number' => $po->po_number,
                'items' => [['po_item_id' => $poItemId, 'quantity' => 1]],
            ])
            ->assertCreated();

        $this->assertSame(1, $trackingCount);
        $this->assertSame(1, $stageCount);
    }

    public function test_ac110_known_po_cor_failure_writes_check_failed_and_no_receiving_changes(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();
        $deal = $this->deal('in_progress');
        $item = $this->dealItem($deal, 2);
        $po = $this->directPo($deal, 'generated', $item);
        $before = $this->receivingSnapshot($deal, $po);

        $baseline = DB::transactionLevel();
        $trackingCount = 0;
        $stageCompletedCount = 0;
        Event::listen(TrackingActionCompleted::class, function (TrackingActionCompleted $event) use (&$trackingCount, $baseline): void {
            $this->assertSame($baseline, DB::transactionLevel());
            $this->assertSame('check.failed', $event->eventType);
            $trackingCount++;
        });
        Event::listen(DealStageCompleted::class, function () use (&$stageCompletedCount): void {
            $stageCompletedCount++;
        });

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/v1/order-tracking/receiving-reports', [
                'po_number' => $po->po_number,
                'items' => [[
                    'po_item_id' => $po->items()->value('po_item_id'),
                    'quantity' => 0,
                ]],
            ])
            ->assertUnprocessable();

        $this->assertSame('Quantity', $response->json('check_name'));
        $this->assertSame(1, $this->failedCheckCount($deal, 'Quantity'));
        $this->assertEquals($before, $this->receivingSnapshot($deal, $po));
        $this->assertSame(1, $trackingCount);
        $this->assertSame(0, $stageCompletedCount);
    }

    public function test_ac111_ac112_ac113_response_shape_nullable_dr_and_serial_count_below_quantity(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();

        foreach ([null, 'DR-112'] as $drNumber) {
            $deal = $this->deal('in_progress');
            $item = $this->dealItem($deal, 3);
            $po = $this->directPo($deal, 'generated', $item);
            $poItemId = $po->items()->value('po_item_id');
            $serial = 'SER-LESS-'.uniqid();

            $response = $this->actingAs($actor, 'sanctum')
                ->postJson('/api/v1/order-tracking/receiving-reports', [
                    'po_number' => $po->po_number,
                    'dr_number' => $drNumber,
                    'items' => [[
                        'po_item_id' => $poItemId,
                        'quantity' => 2,
                        'serials' => [$serial],
                    ]],
                ])
                ->assertCreated();

            $this->assertSame(
                ['rr_id', 'rr_number', 'po_id', 'po_number', 'deal_id', 'dr_number', 'status', 'items', 'po_status', 'stages'],
                array_keys($response->json()),
            );
            $this->assertSame(
                ['rr_item_id', 'po_item_id', 'product_name', 'quantity_received', 'serials'],
                array_keys($response->json('items.0')),
            );
            $this->assertSame($drNumber, $response->json('dr_number'));
            $this->assertSame(2, $response->json('items.0.quantity_received'));
            $this->assertSame([$serial], $response->json('items.0.serials'));
        }
    }

    public function test_ac115_lookup_requires_inventory_tracking_act(): void
    {
        $this->assertInventorySchemaExists();
        $deal = $this->deal('in_progress');
        $item = $this->dealItem($deal);
        $po = $this->directPo($deal, 'generated', $item);
        $employee = $this->actor('employee');

        $before = $this->receivingSnapshot($deal, $po);
        $this->actingAs($employee, 'sanctum')
            ->getJson("/api/v1/order-tracking/purchase-orders/lookup/{$po->po_number}")
            ->assertForbidden();

        $this->assertEquals($before, $this->receivingSnapshot($deal, $po));
        $this->assertSame(0, $this->failedCheckCount($deal, 'PoExists'));
    }

    public function test_ac116_receive_requires_inventory_assignment_and_stage_guard(): void
    {
        $this->assertInventorySchemaExists();
        $deal = $this->deal('in_progress');
        $item = $this->dealItem($deal);
        $po = $this->directPo($deal, 'generated', $item);
        $poItemId = $po->items()->value('po_item_id');
        $employee = $this->actor('employee');
        $payload = [
            'po_number' => $po->po_number,
            'items' => [['po_item_id' => $poItemId, 'quantity' => 1]],
        ];

        $before = $this->receivingSnapshot($deal, $po);
        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/order-tracking/receiving-reports', $payload)
            ->assertForbidden();
        $this->assertEquals($before, $this->receivingSnapshot($deal, $po));

        $assigned = $this->inventoryActor();
        $deal->stages()->where('stage', 'inventory')->update(['status' => 'done', 'completed_at' => now()]);
        $beforeGuard = $this->receivingSnapshot($deal, $po);
        $this->actingAs($assigned, 'sanctum')
            ->postJson('/api/v1/order-tracking/receiving-reports', $payload)
            ->assertForbidden();
        $this->assertEquals($beforeGuard, $this->receivingSnapshot($deal, $po));
        $this->assertSame(0, StageEvent::query()->where('deal_id', $deal->deal_id)->where('event_type', 'check.failed')->count());
    }

    public function test_ac114_active_statuses_claim_items_inactive_statuses_do_not(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->actor('super_admin');

        foreach (['generated', 'partially_received', 'received'] as $status) {
            $deal = $this->deal('not_started');
            $deal->stages()->where('stage', 'purchasing')->update(['status' => 'partial']);
            $deal->stages()->where('stage', 'inventory')->update(['status' => 'not_started']);
            $item = $this->dealItem($deal);
            $this->directPo($deal, $status, $item);
            $this->approvedReview($deal, $actor);

            $this->actingAs($actor, 'sanctum')
                ->postJson($this->createUrl($deal), $this->validCreatePayload($deal, $item))
                ->assertUnprocessable()
                ->assertJsonPath('check_name', 'DuplicatePo');
        }

        foreach (['draft', 'superseded', 'cancelled'] as $status) {
            $deal = $this->deal('not_started');
            $deal->stages()->where('stage', 'purchasing')->update(['status' => 'partial']);
            $deal->stages()->where('stage', 'inventory')->update(['status' => 'not_started']);
            $item = $this->dealItem($deal);
            $this->directPo($deal, $status, $item);
            $this->approvedReview($deal, $actor);

            $this->actingAs($actor, 'sanctum')
                ->postJson($this->createUrl($deal), $this->validCreatePayload($deal, $item))
                ->assertCreated();
        }

        foreach (['generated', 'partially_received', 'received'] as $status) {
            $coverageDeal = $this->deal('not_started');
            $coverageDeal->stages()->where('stage', 'purchasing')->update(['status' => 'partial']);
            $coverageDeal->stages()->where('stage', 'inventory')->update(['status' => 'not_started']);
            $coverageCovered = $this->dealItem($coverageDeal, 1, 'Covered');
            $coverageRemaining = $this->dealItem($coverageDeal, 1, 'Remaining');
            $this->directPo($coverageDeal, $status, $coverageCovered);
            $this->approvedReview($coverageDeal, $actor);

            $draft = $this->actingAs($actor, 'sanctum')
                ->postJson($this->createUrl($coverageDeal), $this->validCreatePayload($coverageDeal, $coverageRemaining))
                ->assertCreated();

            $this->actingAs($actor, 'sanctum')
                ->postJson("/api/v1/order-tracking/purchase-orders/{$draft->json('po_id')}/generate")
                ->assertOk()
                ->assertJsonPath('stages.purchasing', 'done')
                ->assertJsonPath('stages.inventory', 'in_progress');
        }

        foreach (['draft', 'superseded', 'cancelled'] as $status) {
            $coverageDeal = $this->deal('not_started');
            $coverageDeal->stages()->where('stage', 'purchasing')->update(['status' => 'partial']);
            $coverageDeal->stages()->where('stage', 'inventory')->update(['status' => 'not_started']);
            $coverageCovered = $this->dealItem($coverageDeal, 1, 'Covered');
            $coverageRemaining = $this->dealItem($coverageDeal, 1, 'Remaining');
            $this->directPo($coverageDeal, $status, $coverageCovered);
            $this->approvedReview($coverageDeal, $actor);

            $draft = $this->actingAs($actor, 'sanctum')
                ->postJson($this->createUrl($coverageDeal), $this->validCreatePayload($coverageDeal, $coverageRemaining))
                ->assertCreated();

            $this->actingAs($actor, 'sanctum')
                ->postJson("/api/v1/order-tracking/purchase-orders/{$draft->json('po_id')}/generate")
                ->assertOk()
                ->assertJsonPath('stages.purchasing', 'partial')
                ->assertJsonPath('stages.inventory', 'not_started');
        }
    }

    public function test_ac117_all_six_po_statuses_can_be_saved_and_read_back(): void
    {
        // Rollback and data-preservation behavior are verified manually; do not invoke migrations here.
        $this->assertPurchaseOrderSchemaExists();
        $deal = $this->deal('in_progress');
        $item = $this->dealItem($deal);

        foreach (['draft', 'generated', 'superseded', 'partially_received', 'received', 'cancelled'] as $status) {
            $po = $this->directPo($deal, $status, $item);
            $this->assertSame(
                $status,
                DB::table('purchase_orders')->where('po_id', $po->po_id)->value('status'),
            );
        }
    }

    public function test_ac139_timeline_includes_rr_generated_after_a_receipt(): void
    {
        $this->assertInventorySchemaExists();
        $actor = $this->inventoryActor();
        $deal = $this->deal('in_progress');
        $item = $this->dealItem($deal, 2);
        $po = $this->directPo($deal, 'generated', $item);

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/v1/order-tracking/receiving-reports', [
                'po_number' => $po->po_number,
                'items' => [[
                    'po_item_id' => $po->items()->value('po_item_id'),
                    'quantity' => $item->quantity,
                ]],
            ])
            ->assertCreated();

        $response = $this->actingAs($this->actor('super_admin'), 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/timeline")
            ->assertOk()
            ->assertJsonCount(1, 'data.timeline');

        $event = $response->json('data.timeline.0');
        $this->assertSame('rr.generated', $event['type']);
        $this->assertSame('inventory', $event['stage']);
        $this->assertSame($actor->id, $event['user_id']);
        $this->assertNotEmpty($event['occurred_at']);
        $this->assertArrayNotHasKey('reason', $event);
        $this->assertArrayNotHasKey('deal_review_id', $event);
    }

    public function test_ac140_timeline_orders_purchasing_and_inventory_events_chronologically(): void
    {
        $this->assertInventorySchemaExists();
        $deal = $this->deal('in_progress');
        $admin = $this->actor('super_admin');
        $payload = ['po_id' => 140, 'po_number' => 'PO-140'];

        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'inventory',
            'event_type' => 'rr.generated',
            'actor_user_id' => $admin->id,
            'payload' => $payload,
            'created_at' => now()->subMinute(),
        ]);
        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'purchasing',
            'event_type' => 'po.drafted',
            'actor_user_id' => $admin->id,
            'payload' => $payload,
            'created_at' => now()->subMinutes(3),
        ]);
        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'purchasing',
            'event_type' => 'po.generated',
            'actor_user_id' => $admin->id,
            'payload' => $payload,
            'created_at' => now()->subMinutes(2),
        ]);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/timeline")
            ->assertOk()
            ->assertJsonCount(3, 'data.timeline');

        $timeline = $response->json('data.timeline');
        $this->assertSame(
            ['po.drafted', 'po.generated', 'rr.generated'],
            array_column($timeline, 'type'),
        );

        foreach ($timeline as $event) {
            $this->assertSame(
                ['event_id', 'type', 'stage', 'user_id', 'occurred_at'],
                array_keys($event),
            );
        }
    }

    public function test_receiving_updates_the_quantity_received_on_the_po_item(): void
    {
        $actor = $this->inventoryActor();
        $deal = $this->deal('in_progress');
        $po = $this->directPo($deal, 'generated', $this->dealItem($deal, 5));
        $poItem = $po->items()->firstOrFail();

        foreach ([2 => 2, 3 => 5] as $quantity => $expected) {
            $this->actingAs($actor, 'sanctum')
                ->postJson('/api/v1/order-tracking/receiving-reports', [
                    'po_number' => $po->po_number,
                    'items' => [['po_item_id' => $poItem->po_item_id, 'quantity' => $quantity]],
                ])
                ->assertCreated();
            $this->assertSame($expected, $poItem->refresh()->quantity_received);
        }
    }

    private function assertInventorySchemaExists(): void
    {
        $this->assertPurchaseOrderSchemaExists();
        foreach (['receiving_reports', 'receiving_report_items', 'item_serials'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "The {$table} table must exist for the v1.13 Inventory slice.");
        }
    }

    private function assertPurchaseOrderSchemaExists(): void
    {
        $this->assertTrue(Schema::hasTable('purchase_orders'), 'The purchase_orders table must exist.');
        $this->assertTrue(Schema::hasTable('purchase_order_items'), 'The purchase_order_items table must exist.');
    }

    private function actor(string $roleName): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $roleName)->value('role_id'),
            'status' => 'active',
        ]);
    }

    private function inventoryActor(): User
    {
        $actor = $this->actor('employee');
        StageAssignment::create(['user_id' => $actor->id, 'stage' => 'inventory']);

        return $actor;
    }

    private function deal(string $inventoryStatus): Deal
    {
        $deal = Deal::create([
            'deal_number' => 'Inventory Deal '.uniqid(),
            'bitrix_client_ref' => 'inventory-client-'.uniqid(),
            'status' => 'active',
            'imported_at' => now(),
        ]);

        $deal->stages()->createMany([
            ['stage' => 'accounting', 'status' => 'done'],
            ['stage' => 'purchasing', 'status' => 'done'],
            ['stage' => 'inventory', 'status' => $inventoryStatus],
            ['stage' => 'technical', 'status' => 'not_started'],
            ['stage' => 'invoice', 'status' => 'not_started'],
            ['stage' => 'delivery', 'status' => 'not_started'],
            ['stage' => 'collection', 'status' => 'not_started'],
        ]);

        return $deal;
    }

    private function dealItem(Deal $deal, int $quantity = 2, ?string $name = null): object
    {
        return $deal->items()->create([
            'product_name' => $name ?? 'Inventory Widget',
            'quantity' => $quantity,
            'unit_price' => '100.00',
        ]);
    }

    private function directPo(Deal $deal, string $status, object $item): object
    {
        $po = $deal->purchaseOrders()->create([
            'po_number' => 'PO-'.$status.'-'.uniqid(),
            'source_type' => 'customer_order',
            'supplier_id' => $this->supplier('Inventory Supplier')->supplier_id,
            'status' => $status,
        ]);
        $po->items()->create([
            'deal_item_id' => $item->deal_item_id,
            'product_id' => $this->product()->product_id,
            'description' => $item->product_name,
            'quantity_ordered' => $item->quantity,
            'unit_cost' => '50.00',
            'total' => number_format($item->quantity * 50, 2, '.', ''),
        ]);

        return $po;
    }

    private function recordReceipt(object $po, int $quantity): int
    {
        $poItem = $po->items()->firstOrFail();
        $rrId = DB::table('receiving_reports')->insertGetId([
            'rr_number' => 'RR-'.uniqid(),
            'po_id' => $po->po_id,
            'dr_number' => null,
            'status' => $quantity >= $poItem->quantity_ordered ? 'complete' : 'partial',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'rr_id');

        return (int) DB::table('receiving_report_items')->insertGetId([
            'rr_id' => $rrId,
            'po_item_id' => $poItem->po_item_id,
            'quantity_received' => $quantity,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'rr_item_id');
    }

    private function approvedReview(Deal $deal, User $actor): void
    {
        $now = now();
        DB::table('deal_reviews')->insert([
            'deal_id' => $deal->deal_id,
            'payment_mode_id' => DB::table('payment_modes')->where('name', 'cash')->value('id'),
            'payment_term_id' => null,
            'vat_type_id' => DB::table('vat_types')->where('name', 'inclusive')->value('id'),
            'sale_category' => 'products',
            'is_government' => false,
            'withholding_2307_rate_id' => null,
            'subtotal' => '200.00',
            'vat_amount' => '21.43',
            'withholding_amount' => '1.79',
            'total' => '198.21',
            'validated_by' => $actor->id,
            'validated_at' => $now,
            'approved_by' => $actor->id,
            'approved_at' => $now,
            'return_reason' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function validCreatePayload(Deal $deal, object $item): array
    {
        return [
            'po_number' => 'PO-AC114-'.$deal->deal_id.'-'.uniqid(),
            'source_type' => 'customer_order',
            'supplier_id' => $this->supplier('Inventory Supplier')->supplier_id,
            'salesperson_name' => 'Sample Salesperson',
            'deal_remark' => 'Synthetic remark',
            'payment_term_id' => DB::table('payment_terms')
                ->where('type', 'supplier')
                ->where('is_active', true)
                ->value('id'),
            'items' => [[
                'deal_item_id' => $item->deal_item_id,
                'product_id' => $this->product()->product_id,
                'quantity_ordered' => $item->quantity,
                'unit_cost' => '50.00',
            ]],
        ];
    }

    private function createUrl(Deal $deal): string
    {
        return "/api/v1/order-tracking/deals/{$deal->deal_id}/purchase-orders";
    }

    private function failedCheckCount(Deal $deal, string $checkName): int
    {
        return StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'inventory')
            ->where('event_type', 'check.failed')
            ->get()
            ->filter(fn (StageEvent $event): bool => ($event->payload['check_name'] ?? null) === $checkName)
            ->count();
    }

    private function receivingSnapshot(Deal $deal, object $po): array
    {
        $snapshot = [
            'po' => DB::table('purchase_orders')->where('po_id', $po->po_id)->first(),
            'stages' => DB::table('deal_stages')->where('deal_id', $deal->deal_id)->orderBy('deal_stage_id')->get()->toArray(),
        ];

        if (Schema::hasTable('receiving_reports')) {
            $snapshot['reports'] = DB::table('receiving_reports')->whereIn(
                'po_id',
                DB::table('purchase_orders')->where('deal_id', $deal->deal_id)->pluck('po_id'),
            )->get()->toArray();
        }
        if (Schema::hasTable('receiving_report_items')) {
            $snapshot['report_items'] = DB::table('receiving_report_items')->get()->toArray();
        }
        if (Schema::hasTable('item_serials')) {
            $snapshot['serials'] = DB::table('item_serials')
                ->where('deal_id', $deal->deal_id)
                ->get()
                ->toArray();
        }

        return $snapshot;
    }
}
