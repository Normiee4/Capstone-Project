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

class PurchasingStageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);
    }

    public function test_ac66_unapproved_deal_cannot_create_a_po(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $item = $this->item($deal);

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $this->validCreatePayload($deal, $item))
            ->assertUnprocessable();

        $this->assertSame('DealApproved', $response->json('check_name'));
        $this->assertNotEmpty($response->json('reason'));
        $this->assertSame(['check_name', 'reason'], array_keys($response->json()));
        $this->assertSame(1, $this->failedCheckCount($deal, 'DealApproved'));
        $this->assertSame(0, DB::table('purchase_orders')->where('deal_id', $deal->deal_id)->count());
    }

    public function test_ac67_approved_deal_creates_draft_po_and_copies_item_name(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $item = $this->item($deal);
        $this->approvedReview($deal, $actor);
        $beforePurchasing = $this->stageSnapshot($deal, 'purchasing');
        $payload = $this->validCreatePayload($deal, $item);
        $payload['po_number'] = 'PO-AC67-'.$deal->deal_id;
        $payload['items'][0]['unit_cost'] = '37.50';

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $payload)
            ->assertCreated();

        $this->assertSame('draft', $response->json('status'));
        $this->assertSame($deal->deal_id, $response->json('deal_id'));
        $this->assertSame($deal->deal_number, $response->json('deal_number'));
        $this->assertSame('customer_order', $response->json('source_type'));
        $this->assertSame('Test Supplier', $response->json('supplier_name'));
        $this->assertSame('PO-AC67-'.($deal->deal_id), $response->json('po_number'));
        $this->assertSame('Synthetic Widget', $response->json('items.0.product_name'));
        $this->assertSame(2, $response->json('items.0.quantity'));
        $this->assertSame('37.50', $response->json('items.0.unit_cost'));
        $this->assertSame('75.00', $response->json('items.0.line_total'));
        $this->assertSame('75.00', $response->json('total'));
        $this->assertSame(
            ['po_id', 'po_number', 'deal_id', 'deal_number', 'source_type', 'supplier_name', 'payment_term_id', 'status', 'items', 'total'],
            array_keys($response->json()),
        );
        $this->assertSame(
            ['po_item_id', 'deal_item_id', 'product_name', 'quantity', 'unit_cost', 'line_total'],
            array_keys($response->json('items.0')),
        );
        $this->assertDatabaseHas('purchase_orders', [
            'deal_id' => $deal->deal_id,
            'po_number' => 'PO-AC67-'.$deal->deal_id,
            'status' => 'draft',
            'source_type' => 'customer_order',
            'supplier_name' => 'Test Supplier',
        ]);
        $this->assertDatabaseHas('purchase_order_items', [
            'deal_item_id' => $item->deal_item_id,
            'product_name' => 'Synthetic Widget',
            'quantity' => 2,
            'unit_cost' => '37.50',
        ]);
        $this->assertEquals($beforePurchasing, $this->stageSnapshot($deal, 'purchasing'));
        $this->assertSame(1, StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'purchasing')
            ->where('event_type', 'po.drafted')
            ->count());
    }

    public function test_ac68_create_with_no_items_returns_has_items_without_creating_po(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $this->approvedReview($deal, $actor);

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), [
                'po_number' => 'PO-AC68-'.$deal->deal_id,
                'source_type' => 'customer_order',
                'supplier_name' => 'Test Supplier',
                'items' => [],
            ])
            ->assertUnprocessable();

        $this->assertSame('HasItems', $response->json('check_name'));
        $this->assertNotEmpty($response->json('reason'));
        $this->assertSame(['check_name', 'reason'], array_keys($response->json()));
        $this->assertSame(1, $this->failedCheckCount($deal, 'HasItems'));
        $this->assertSame(0, DB::table('purchase_orders')->where('deal_id', $deal->deal_id)->count());
    }

    public function test_ac69_wrong_quantity_or_foreign_item_returns_item_quantity(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $item = $this->item($deal);
        $this->approvedReview($deal, $actor);
        $otherDeal = $this->deal('in_progress');
        $foreignItem = $this->item($otherDeal);

        $wrongQuantity = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), [
                'po_number' => 'PO-AC69A-'.$deal->deal_id,
                'source_type' => 'customer_order',
                'supplier_name' => 'Test Supplier',
                'items' => [[
                    'deal_item_id' => $item->deal_item_id,
                    'quantity' => $item->quantity + 1,
                    'unit_cost' => '10.00',
                ]],
            ])
            ->assertUnprocessable();
        $foreignItemResponse = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), [
                'po_number' => 'PO-AC69B-'.$deal->deal_id,
                'source_type' => 'customer_order',
                'supplier_name' => 'Test Supplier',
                'items' => [[
                    'deal_item_id' => $foreignItem->deal_item_id,
                    'quantity' => $foreignItem->quantity,
                    'unit_cost' => '10.00',
                ]],
            ])
            ->assertUnprocessable();

        $this->assertSame('ItemQuantity', $wrongQuantity->json('check_name'));
        $this->assertSame('ItemQuantity', $foreignItemResponse->json('check_name'));
        $this->assertSame(['check_name', 'reason'], array_keys($wrongQuantity->json()));
        $this->assertSame(['check_name', 'reason'], array_keys($foreignItemResponse->json()));
        $this->assertSame(2, $this->failedCheckCount($deal, 'ItemQuantity'));
        $this->assertSame(0, DB::table('purchase_orders')->where('deal_id', $deal->deal_id)->count());
    }

    public function test_ac70_restock_source_type_is_not_supported(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $item = $this->item($deal);
        $this->approvedReview($deal, $actor);

        $payload = $this->validCreatePayload($deal, $item);
        $payload['po_number'] = 'PO-AC70-'.$deal->deal_id;
        $payload['source_type'] = 'restock';

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $payload)
            ->assertUnprocessable();

        $this->assertSame('SourceType', $response->json('check_name'));
        $this->assertNotEmpty($response->json('reason'));
        $this->assertSame(['check_name', 'reason'], array_keys($response->json()));
        $this->assertSame(1, $this->failedCheckCount($deal, 'SourceType'));
        $this->assertSame(0, DB::table('purchase_orders')->where('deal_id', $deal->deal_id)->count());
    }

    public function test_ac71_customer_order_requires_supplier_but_reserved_does_not(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $item = $this->item($deal);
        $this->approvedReview($deal, $actor);

        $customerPayload = $this->validCreatePayload($deal, $item);
        $customerPayload['po_number'] = 'PO-AC71A-'.$deal->deal_id;
        $customerPayload['supplier_name'] = null;
        $customerResponse = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $customerPayload)
            ->assertUnprocessable();

        $reservedPayload = $this->validCreatePayload($deal, $item);
        $reservedPayload['po_number'] = 'PO-AC71B-'.$deal->deal_id;
        $reservedPayload['source_type'] = 'reserved';
        $reservedPayload['supplier_name'] = null;
        $reservedResponse = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $reservedPayload)
            ->assertCreated();

        $this->assertSame('Supplier', $customerResponse->json('check_name'));
        $this->assertSame(['check_name', 'reason'], array_keys($customerResponse->json()));
        $this->assertSame('draft', $reservedResponse->json('status'));
        $this->assertSame('reserved', $reservedResponse->json('source_type'));
        $this->assertNull($reservedResponse->json('supplier_name'));
        $this->assertSame(1, $this->failedCheckCount($deal, 'Supplier'));
        $this->assertSame(1, DB::table('purchase_orders')->where('deal_id', $deal->deal_id)->count());
    }

    public function test_ac72_missing_or_zero_unit_cost_returns_item_price(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $item = $this->item($deal);
        $this->approvedReview($deal, $actor);

        $missing = $this->validCreatePayload($deal, $item);
        $missing['po_number'] = 'PO-AC72A-'.$deal->deal_id;
        unset($missing['items'][0]['unit_cost']);
        $missingResponse = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $missing)
            ->assertUnprocessable();

        $zero = $this->validCreatePayload($deal, $item);
        $zero['po_number'] = 'PO-AC72B-'.$deal->deal_id;
        $zero['items'][0]['unit_cost'] = '0.00';
        $zeroResponse = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $zero)
            ->assertUnprocessable();

        $this->assertSame('ItemPrice', $missingResponse->json('check_name'));
        $this->assertSame('ItemPrice', $zeroResponse->json('check_name'));
        $this->assertSame(['check_name', 'reason'], array_keys($missingResponse->json()));
        $this->assertSame(['check_name', 'reason'], array_keys($zeroResponse->json()));
        $this->assertSame(2, $this->failedCheckCount($deal, 'ItemPrice'));
        $this->assertSame(0, DB::table('purchase_orders')->where('deal_id', $deal->deal_id)->count());
    }

    public function test_ac73_duplicate_items_and_generated_po_items_are_rejected_but_drafts_do_not_block(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $item = $this->item($deal);
        $this->approvedReview($deal, $actor);

        $repeated = $this->validCreatePayload($deal, $item);
        $repeated['po_number'] = 'PO-AC73A-'.$deal->deal_id;
        $repeated['items'][] = $repeated['items'][0];
        $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $repeated)
            ->assertUnprocessable()
            ->assertJsonPath('check_name', 'DuplicatePo');

        $draftOnePayload = $this->validCreatePayload($deal, $item);
        $draftOnePayload['po_number'] = 'PO-AC73B-'.$deal->deal_id;
        $draftOne = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $draftOnePayload)
            ->assertCreated();

        $draftTwoPayload = $this->validCreatePayload($deal, $item);
        $draftTwoPayload['po_number'] = 'PO-AC73C-'.$deal->deal_id;
        $draftTwoPayload['supplier_name'] = 'Second Supplier';
        $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $draftTwoPayload)
            ->assertCreated();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/purchase-orders/{$draftOne->json('po_id')}/generate")
            ->assertOk();

        $afterGenerated = $this->validCreatePayload($deal, $item);
        $afterGenerated['po_number'] = 'PO-AC73D-'.$deal->deal_id;
        $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $afterGenerated)
            ->assertUnprocessable()
            ->assertJsonPath('check_name', 'DuplicatePo');

        $this->assertSame(2, DB::table('purchase_orders')->where('deal_id', $deal->deal_id)->count());
        $this->assertSame(2, StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'purchasing')
            ->where('event_type', 'po.drafted')
            ->count());
        $this->assertSame(2, $this->failedCheckCount($deal, 'DuplicatePo'));
    }

    public function test_ac74_preview_and_generate_full_coverage_exact_totals_and_stages(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $item = $this->item($deal);
        $this->approvedReview($deal, $actor);

        $created = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $this->validCreatePayload($deal, $item))
            ->assertCreated();
        $poId = $created->json('po_id');

        $preview = $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/order-tracking/purchase-orders/{$poId}/preview")
            ->assertOk();

        $this->assertSame('25.00', $preview->json('items.0.line_total'));
        $this->assertSame('25.00', $preview->json('total'));
        $this->assertSame('12.50', $preview->json('items.0.unit_cost'));
        $this->assertSame(
            ['po_id', 'po_number', 'deal_id', 'deal_number', 'source_type', 'supplier_name', 'payment_term_id', 'status', 'items', 'total'],
            array_keys($preview->json()),
        );

        $generated = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/purchase-orders/{$poId}/generate")
            ->assertOk();

        $this->assertSame('25.00', $generated->json('total'));
        $this->assertSame('generated', $generated->json('status'));
        $this->assertSame('done', $generated->json('stages.purchasing'));
        $this->assertSame('in_progress', $generated->json('stages.inventory'));
        $this->assertSame(
            ['po_id', 'po_number', 'deal_id', 'deal_number', 'source_type', 'supplier_name', 'payment_term_id', 'status', 'items', 'total', 'stages'],
            array_keys($generated->json()),
        );
        $this->assertSame('done', $deal->stages()->where('stage', 'purchasing')->value('status'));
        $this->assertSame('in_progress', $deal->stages()->where('stage', 'inventory')->value('status'));
        $this->assertSame('generated', DB::table('purchase_orders')->where('po_id', $poId)->value('status'));
        $this->assertSame(1, StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'purchasing')
            ->where('event_type', 'po.generated')
            ->count());
    }

    public function test_ac75_split_items_across_pos_move_from_partial_to_done(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $first = $deal->items()->create([
            'product_name' => 'First Item',
            'quantity' => 1,
            'unit_price' => '10.00',
        ]);
        $second = $deal->items()->create([
            'product_name' => 'Second Item',
            'quantity' => 1,
            'unit_price' => '20.00',
        ]);
        $this->approvedReview($deal, $actor);

        $firstPayload = $this->validCreatePayload($deal, $first);
        $firstPayload['po_number'] = 'PO-AC75A-'.$deal->deal_id;
        $firstPayload['items'][0]['unit_cost'] = '10.00';
        $firstPo = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $firstPayload)
            ->assertCreated();

        $secondPayload = $this->validCreatePayload($deal, $second);
        $secondPayload['po_number'] = 'PO-AC75B-'.$deal->deal_id;
        $secondPayload['items'][0]['unit_cost'] = '20.00';
        $secondPo = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $secondPayload)
            ->assertCreated();

        $firstGenerated = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/purchase-orders/{$firstPo->json('po_id')}/generate")
            ->assertOk();

        $this->assertSame('partial', $firstGenerated->json('stages.purchasing'));
        $this->assertSame('not_started', $firstGenerated->json('stages.inventory'));
        $this->assertSame('partial', $deal->stages()->where('stage', 'purchasing')->value('status'));
        $this->assertSame('not_started', $deal->stages()->where('stage', 'inventory')->value('status'));

        $secondGenerated = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/purchase-orders/{$secondPo->json('po_id')}/generate")
            ->assertOk();

        $this->assertSame('done', $secondGenerated->json('stages.purchasing'));
        $this->assertSame('in_progress', $secondGenerated->json('stages.inventory'));
        $this->assertSame('done', $deal->stages()->where('stage', 'purchasing')->value('status'));
        $this->assertSame('in_progress', $deal->stages()->where('stage', 'inventory')->value('status'));
        $this->assertSame(2, StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'purchasing')
            ->where('event_type', 'po.generated')
            ->count());
    }

    public function test_ac76_repeat_generation_returns_po_locked_without_changes(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $item = $this->item($deal);
        $this->approvedReview($deal, $actor);

        $created = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $this->validCreatePayload($deal, $item))
            ->assertCreated();
        $poId = $created->json('po_id');
        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/purchase-orders/{$poId}/generate")
            ->assertOk();

        $beforePo = DB::table('purchase_orders')->where('po_id', $poId)->first();
        $beforeStages = $this->stageSnapshot($deal);
        $beforeEvents = StageEvent::query()->where('deal_id', $deal->deal_id)->count();

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/purchase-orders/{$poId}/generate")
            ->assertUnprocessable();

        $this->assertSame('PoLocked', $response->json('check_name'));
        $this->assertNotEmpty($response->json('reason'));
        $this->assertSame(['check_name', 'reason'], array_keys($response->json()));
        $this->assertEquals($beforePo, DB::table('purchase_orders')->where('po_id', $poId)->first());
        $this->assertEquals($beforeStages, $this->stageSnapshot($deal));
        $this->assertSame($beforeEvents, StageEvent::query()->where('deal_id', $deal->deal_id)->count());
    }

    public function test_ac77_authentication_and_purchasing_assignment_are_required(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $item = $this->item($deal);
        $this->approvedReview($deal, $actor);
        $payload = $this->validCreatePayload($deal, $item);

        $this->postJson($this->createUrl($deal), $payload)
            ->assertUnauthorized();

        $created = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $payload)
            ->assertCreated();

        $this->app['auth']->forgetGuards();
        $this->postJson("/api/v1/order-tracking/purchase-orders/{$created->json('po_id')}/generate")
            ->assertUnauthorized();

        $unassigned = $this->actor('employee');
        $this->actingAs($unassigned, 'sanctum')
            ->postJson($this->createUrl($deal), $payload)
            ->assertForbidden();
        $this->actingAs($unassigned, 'sanctum')
            ->postJson("/api/v1/order-tracking/purchase-orders/{$created->json('po_id')}/generate")
            ->assertForbidden();

        $assigned = $this->actor('employee');
        StageAssignment::create(['user_id' => $assigned->id, 'stage' => 'purchasing']);
        $deal->stages()->where('stage', 'purchasing')->update(['status' => 'done']);

        $donePayload = $this->validCreatePayload($deal, $item);
        $donePayload['po_number'] = 'PO-AC77-DONE-'.$deal->deal_id;
        $this->actingAs($assigned, 'sanctum')
            ->postJson($this->createUrl($deal), $donePayload)
            ->assertForbidden();
    }

    public function test_ac134_deal_purchase_order_list_includes_mixed_statuses_in_po_id_order(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $item = $this->item($deal);

        $received = $this->directPo($deal, $item, 'received', 'AC134-RECEIVED');
        $draft = $this->directPo($deal, $item, 'draft', 'AC134-DRAFT');
        $generated = $this->directPo($deal, $item, 'generated', 'AC134-GENERATED');

        $otherDeal = $this->deal('in_progress');
        $otherItem = $this->item($otherDeal);
        $this->directPo($otherDeal, $otherItem, 'draft', 'AC134-OTHER');

        $expectedIds = collect([$received, $draft, $generated])
            ->pluck('po_id')
            ->sort()
            ->values()
            ->all();

        $response = $this->actingAs($actor, 'sanctum')
            ->getJson($this->createUrl($deal))
            ->assertOk();

        $actualIds = array_column($response->json('data'), 'po_id');

        $this->assertSame($expectedIds, $actualIds);
        $this->assertContains($draft->po_id, $actualIds);
        $this->assertNotContains(
            DB::table('purchase_orders')->where('deal_id', $otherDeal->deal_id)->value('po_id'),
            $actualIds,
        );
    }

    public function test_ac135_deal_purchase_order_list_returns_empty_data(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');

        $this->actingAs($actor, 'sanctum')
            ->getJson($this->createUrl($deal))
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }

    public function test_ac136_deal_purchase_order_list_matches_preview_shape_and_money_format(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $item = $this->item($deal);
        $this->directPo($deal, $item, 'draft', 'AC136-DRAFT', '37.50');

        $response = $this->actingAs($actor, 'sanctum')
            ->getJson($this->createUrl($deal))
            ->assertOk();

        $this->assertCount(1, $response->json('data'));
        foreach ($response->json('data') as $entry) {
            $this->assertSame(
                ['po_id', 'po_number', 'deal_id', 'deal_number', 'source_type', 'supplier_name', 'payment_term_id', 'status', 'items', 'total'],
                array_keys($entry),
            );
            $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $entry['total']);

            foreach ($entry['items'] as $poItem) {
                $this->assertSame(
                    ['po_item_id', 'deal_item_id', 'product_name', 'quantity', 'unit_cost', 'line_total'],
                    array_keys($poItem),
                );
                $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $poItem['unit_cost']);
                $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $poItem['line_total']);
            }
        }

        $this->assertSame('37.50', $response->json('data.0.items.0.unit_cost'));
        $this->assertSame('75.00', $response->json('data.0.items.0.line_total'));
        $this->assertSame('75.00', $response->json('data.0.total'));
    }

    public function test_ac137_deal_purchase_order_list_authentication_and_authorization(): void
    {
        $this->assertPurchasingSchemaExists();
        $deal = $this->deal('in_progress');

        $this->getJson($this->createUrl($deal))
            ->assertUnauthorized();

        $unownedEmployee = $this->actor('employee');
        $this->actingAs($unownedEmployee, 'sanctum')
            ->getJson($this->createUrl($deal))
            ->assertForbidden();

        $admin = $this->actor('super_admin');
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/order-tracking/deals/99999999/purchase-orders')
            ->assertNotFound();
    }

    public function test_ac138_deal_purchase_order_list_is_read_only(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $item = $this->item($deal);
        $this->directPo($deal, $item, 'draft', 'AC138-DRAFT');
        $this->directPo($deal, $item, 'generated', 'AC138-GENERATED');

        $beforeStages = $this->stageSnapshot($deal);
        $beforePoStatuses = DB::table('purchase_orders')
            ->where('deal_id', $deal->deal_id)
            ->orderBy('po_id')
            ->pluck('status', 'po_id')
            ->all();
        $beforeEventCount = StageEvent::query()->where('deal_id', $deal->deal_id)->count();

        Event::fake([
            TrackingActionCompleted::class,
            DealStageCompleted::class,
        ]);

        $this->actingAs($actor, 'sanctum')
            ->getJson($this->createUrl($deal))
            ->assertOk();

        $this->assertEquals($beforeStages, $this->stageSnapshot($deal));
        $this->assertSame(
            $beforePoStatuses,
            DB::table('purchase_orders')
                ->where('deal_id', $deal->deal_id)
                ->orderBy('po_id')
                ->pluck('status', 'po_id')
                ->all(),
        );
        $this->assertSame(
            $beforeEventCount,
            StageEvent::query()->where('deal_id', $deal->deal_id)->count(),
        );
        Event::assertNotDispatched(TrackingActionCompleted::class);
        Event::assertNotDispatched(DealStageCompleted::class);
    }

    private function assertPurchasingSchemaExists(): void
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

    private function deal(string $purchasingStatus): Deal
    {
        $deal = Deal::create([
            'deal_number' => 'Deal #'.uniqid(),
            'bitrix_client_ref' => 'client-test-'.uniqid(),
            'status' => 'active',
            'imported_at' => now(),
        ]);

        $deal->stages()->createMany([
            ['stage' => 'accounting', 'status' => 'done'],
            ['stage' => 'purchasing', 'status' => $purchasingStatus],
        ]);

        $deal->stages()->where('stage', 'inventory')->exists()
            ?: $deal->stages()->create(['stage' => 'inventory', 'status' => 'not_started']);

        return $deal;
    }

    private function item(Deal $deal): object
    {
        return $deal->items()->create([
            'product_name' => 'Synthetic Widget',
            'quantity' => 2,
            'unit_price' => '100.00',
        ]);
    }

    private function directPo(
        Deal $deal,
        object $item,
        string $status,
        string $suffix,
        string $unitCost = '12.50',
    ): object {
        $po = $deal->purchaseOrders()->create([
            'po_number' => 'PO-'.$suffix.'-'.$deal->deal_id,
            'source_type' => 'customer_order',
            'supplier_name' => 'Test Supplier',
            'payment_term_id' => DB::table('payment_terms')
                ->where('type', 'supplier')
                ->where('is_active', true)
                ->value('id'),
            'status' => $status,
        ]);

        $po->items()->create([
            'deal_item_id' => $item->deal_item_id,
            'product_name' => $item->product_name,
            'quantity' => $item->quantity,
            'unit_cost' => $unitCost,
        ]);

        return $po;
    }

    private function approvedReview(Deal $deal, User $actor): object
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

        return DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->first();
    }

    private function validCreatePayload(Deal $deal, object $item): array
    {
        return [
            'po_number' => 'PO-AC-'.$deal->deal_id,
            'source_type' => 'customer_order',
            'supplier_name' => 'Test Supplier',
            'payment_term_id' => DB::table('payment_terms')
                ->where('type', 'supplier')
                ->where('is_active', true)
                ->value('id'),
            'items' => [[
                'deal_item_id' => $item->deal_item_id,
                'quantity' => $item->quantity,
                'unit_cost' => '12.50',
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
            ->where('stage', 'purchasing')
            ->where('event_type', 'check.failed')
            ->get()
            ->filter(fn (StageEvent $event): bool => ($event->payload['check_name'] ?? null) === $checkName)
            ->count();
    }

    private function stageSnapshot(Deal $deal, ?string $stage = null): array
    {
        $query = DB::table('deal_stages')->where('deal_id', $deal->deal_id);
        if ($stage !== null) {
            $query->where('stage', $stage);
        }

        return $query->orderBy('deal_stage_id')->get()->toArray();
    }
}
