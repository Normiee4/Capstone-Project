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
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PurchasingStageTest extends TestCase
{
    use CreatesCatalog;
    use RefreshDatabase;

    private const RESTOCK_URL = '/api/v1/order-tracking/purchase-orders/restock';

    private const PREVIEW_KEYS = [
        'po_id', 'po_number', 'deal_id', 'deal_number', 'source_type', 'supplier_id', 'supplier_name',
        'payment_term_id', 'ewt', 'request_date', 'encoded_by', 'delivery_days', 'ship_to', 'po_paid',
        'salesperson_name', 'deal_remark', 'status', 'items', 'total',
    ];

    private const PREVIEW_ITEM_KEYS = [
        'po_item_id', 'deal_item_id', 'product_id', 'item_code', 'description',
        'quantity_ordered', 'unit_cost', 'total', 'quantity_received',
    ];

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

    public function test_ac67_approved_deal_creates_draft_po_and_copies_product_description(): void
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
        $this->assertSame('Catalog Widget', $response->json('items.0.description'));
        $this->assertSame(2, $response->json('items.0.quantity_ordered'));
        $this->assertSame('37.50', $response->json('items.0.unit_cost'));
        $this->assertSame('75.00', $response->json('items.0.total'));
        $this->assertSame('75.00', $response->json('total'));
        $this->assertSame(
            self::PREVIEW_KEYS,
            array_keys($response->json()),
        );
        $this->assertSame(
            self::PREVIEW_ITEM_KEYS,
            array_keys($response->json('items.0')),
        );
        $this->assertDatabaseHas('purchase_orders', [
            'deal_id' => $deal->deal_id,
            'po_number' => 'PO-AC67-'.$deal->deal_id,
            'status' => 'draft',
            'source_type' => 'customer_order',
            'supplier_id' => $payload['supplier_id'],
        ]);
        $this->assertDatabaseHas('purchase_order_items', [
            'deal_item_id' => $item->deal_item_id,
            'description' => 'Catalog Widget',
            'quantity_ordered' => 2,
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
                ...$this->validCreatePayload($deal, $this->item($deal)),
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
                ...$this->validCreatePayload($deal, $item),
                'items' => [[
                    'deal_item_id' => $item->deal_item_id,
                    'product_id' => $this->product()->product_id,
                    'quantity_ordered' => $item->quantity + 1,
                    'unit_cost' => '10.00',
                ]],
            ])
            ->assertUnprocessable();
        $foreignItemResponse = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), [
                ...$this->validCreatePayload($deal, $foreignItem),
                'items' => [[
                    'deal_item_id' => $foreignItem->deal_item_id,
                    'product_id' => $this->product()->product_id,
                    'quantity_ordered' => $foreignItem->quantity,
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

    public function test_ac70_restock_and_reserved_source_types_are_rejected(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $item = $this->item($deal);
        $this->approvedReview($deal, $actor);

        foreach (['restock', 'reserved'] as $sourceType) {
            $response = $this->actingAs($actor, 'sanctum')
                ->postJson($this->createUrl($deal), [
                    ...$this->validCreatePayload($deal, $item),
                    'source_type' => $sourceType,
                ])
                ->assertUnprocessable();

            $this->assertSame('SourceType', $response->json('check_name'));
            $this->assertNotEmpty($response->json('reason'));
            $this->assertSame(['check_name', 'reason'], array_keys($response->json()));
        }

        $this->assertSame(2, $this->failedCheckCount($deal, 'SourceType'));
        $this->assertSame(0, DB::table('purchase_orders')->where('deal_id', $deal->deal_id)->count());
    }

    public function test_ac71_customer_order_requires_a_supplier(): void
    {
        $this->assertPurchasingSchemaExists();
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $item = $this->item($deal);
        $this->approvedReview($deal, $actor);

        $payload = $this->validCreatePayload($deal, $item);
        unset($payload['supplier_id']);
        $response = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $payload)
            ->assertUnprocessable();

        $this->assertSame('Supplier', $response->json('check_name'));
        $this->assertSame(['check_name', 'reason'], array_keys($response->json()));
        $this->assertSame(1, $this->failedCheckCount($deal, 'Supplier'));
        $this->assertSame(0, DB::table('purchase_orders')->where('deal_id', $deal->deal_id)->count());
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
        $draftTwoPayload['supplier_id'] = $this->supplier('Second Supplier')->supplier_id;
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

        $this->assertSame('25.00', $preview->json('items.0.total'));
        $this->assertSame('25.00', $preview->json('total'));
        $this->assertSame('12.50', $preview->json('items.0.unit_cost'));
        $this->assertSame(
            self::PREVIEW_KEYS,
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
            [...self::PREVIEW_KEYS, 'stages'],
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
                self::PREVIEW_KEYS,
                array_keys($entry),
            );
            $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $entry['total']);

            foreach ($entry['items'] as $poItem) {
                $this->assertSame(
                    self::PREVIEW_ITEM_KEYS,
                    array_keys($poItem),
                );
                $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $poItem['unit_cost']);
                $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $poItem['total']);
            }
        }

        $this->assertSame('37.50', $response->json('data.0.items.0.unit_cost'));
        $this->assertSame('75.00', $response->json('data.0.items.0.total'));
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

    public function test_ac179_salesperson_and_deal_remark_are_required(): void
    {
        [$actor, $deal, $item] = $this->approvedDeal();

        foreach (['salesperson_name', 'deal_remark'] as $field) {
            foreach ([null, '   '] as $value) {
                $this->actingAs($actor, 'sanctum')
                    ->postJson($this->createUrl($deal), [
                        ...$this->validCreatePayload($deal, $item),
                        $field => $value,
                    ])
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors($field);
            }
        }

        $this->assertDatabaseCount('purchase_orders', 0);
        $this->assertSame(0, StageEvent::query()->where('deal_id', $deal->deal_id)->count());
    }

    public function test_ac180_supplier_terms_and_ewt_are_copied_when_not_sent(): void
    {
        [$actor, $deal, $item] = $this->approvedDeal();
        $supplier = $this->supplier('Default Supplier', [
            'default_payment_term_id' => $this->supplierTerm('30 DAYS PDC'),
            'default_ewt' => true,
        ]);
        $payload = $this->validCreatePayload($deal, $item);
        $payload['supplier_id'] = $supplier->supplier_id;
        unset($payload['payment_term_id']);

        $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $payload)
            ->assertCreated()
            ->assertJsonPath('payment_term_id', $this->supplierTerm('30 DAYS PDC'))
            ->assertJsonPath('ewt', true)
            ->assertJsonPath('encoded_by', $actor->id)
            ->assertJsonPath('source_type', 'customer_order')
            ->assertJsonPath('supplier_id', $supplier->supplier_id)
            ->assertJsonPath('supplier_name', 'Default Supplier')
            ->assertJsonPath('salesperson_name', 'Sample Salesperson')
            ->assertJsonPath('deal_remark', 'Synthetic remark')
            ->assertJsonPath('request_date', now()->toDateString())
            ->assertJsonPath('ship_to', config('order_tracking.default_ship_to'))
            ->assertJsonPath('po_paid', false);
    }

    public function test_ac181_sent_terms_and_ewt_win_over_the_supplier_defaults(): void
    {
        [$actor, $deal, $item] = $this->approvedDeal();
        $defaults = [
            'default_payment_term_id' => $this->supplierTerm('30 DAYS PDC'),
            'default_ewt' => true,
        ];
        $supplier = $this->supplier('Default Supplier', $defaults);
        $payload = [
            ...$this->validCreatePayload($deal, $item),
            'supplier_id' => $supplier->supplier_id,
            'ewt' => false,
        ];

        $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), [
                ...$payload,
                'payment_term_id' => $this->supplierTerm('PREPAID'),
            ])
            ->assertCreated()
            ->assertJsonPath('payment_term_id', $this->supplierTerm('PREPAID'))
            ->assertJsonPath('ewt', false);
        $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), [
                ...$payload,
                'po_number' => 'PO-AC181-NULL',
                'payment_term_id' => null,
            ])
            ->assertCreated()
            ->assertJsonPath('payment_term_id', null);

        $this->assertDatabaseHas('suppliers', ['supplier_id' => $supplier->supplier_id, ...$defaults]);
    }

    public function test_ac182_terms_and_ewt_can_be_edited_on_a_draft(): void
    {
        [, $deal, $item] = $this->approvedDeal();
        $actor = $this->actor('employee');
        StageAssignment::create(['user_id' => $actor->id, 'stage' => 'purchasing']);
        $supplier = $this->supplier('Edited Supplier', [
            'default_payment_term_id' => $this->supplierTerm('COD'),
        ]);
        $payload = $this->validCreatePayload($deal, $item);
        $payload['supplier_id'] = $supplier->supplier_id;
        unset($payload['payment_term_id']);
        $poId = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $payload)
            ->assertCreated()
            ->json('po_id');

        Event::fake([TrackingActionCompleted::class]);
        $response = $this->actingAs($actor, 'sanctum')
            ->patchJson("/api/v1/order-tracking/purchase-orders/{$poId}", [
                'payment_term_id' => $this->supplierTerm('PREPAID'),
                'ewt' => true,
            ])
            ->assertOk()
            ->assertJsonPath('payment_term_id', $this->supplierTerm('PREPAID'))
            ->assertJsonPath('ewt', true);
        $this->assertSame(self::PREVIEW_KEYS, array_keys($response->json()));

        $event = StageEvent::query()->where('event_type', 'po.terms_updated')->sole();
        $this->assertSame('purchasing', $event->stage);
        $this->assertEquals(
            ['payment_term_id' => $this->supplierTerm('COD'), 'ewt' => false],
            $event->payload['before'],
        );
        $this->assertEquals(
            ['payment_term_id' => $this->supplierTerm('PREPAID'), 'ewt' => true],
            $event->payload['after'],
        );
        Event::assertDispatchedTimes(TrackingActionCompleted::class, 1);
        $this->assertDatabaseHas('suppliers', [
            'supplier_id' => $supplier->supplier_id,
            'default_payment_term_id' => $this->supplierTerm('COD'),
            'default_ewt' => false,
        ]);

        $timeline = $this->actingAs($this->actor('super_admin'), 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/timeline")
            ->assertOk()
            ->json('data.timeline');
        $this->assertContains('po.terms_updated', array_column($timeline, 'type'));
    }

    public function test_ac182_editing_terms_needs_the_purchasing_stage(): void
    {
        [, $deal, $item] = $this->approvedDeal();
        $po = $this->directPo($deal, $item, 'draft', 'AC182');
        $url = "/api/v1/order-tracking/purchase-orders/{$po->po_id}";

        $this->patchJson($url, ['ewt' => true])->assertUnauthorized();

        $inventoryEmployee = $this->actor('employee');
        StageAssignment::create(['user_id' => $inventoryEmployee->id, 'stage' => 'inventory']);
        $this->actingAs($inventoryEmployee, 'sanctum')
            ->patchJson($url, ['ewt' => true])
            ->assertForbidden();

        $deal->stages()->where('stage', 'purchasing')->update(['status' => 'done']);
        $this->actingAs($this->actor('super_admin'), 'sanctum')
            ->patchJson($url, ['ewt' => true])
            ->assertForbidden();

        $this->assertFalse($po->refresh()->ewt);
    }

    public function test_ac183_a_po_that_is_not_a_draft_is_locked(): void
    {
        [$actor, $deal, $item] = $this->approvedDeal();

        foreach (['generated', 'received', 'cancelled'] as $status) {
            $po = $this->directPo($deal, $item, $status, 'AC183-'.$status);
            $this->actingAs($actor, 'sanctum')
                ->patchJson("/api/v1/order-tracking/purchase-orders/{$po->po_id}", ['ewt' => true])
                ->assertUnprocessable()
                ->assertJsonPath('check_name', 'PoLocked');
            $this->assertFalse($po->refresh()->ewt);
        }

        $this->assertSame(0, StageEvent::query()->where('deal_id', $deal->deal_id)->count());
    }

    public function test_ac184_invalid_terms_edits_are_rejected(): void
    {
        [$actor, $deal, $item] = $this->approvedDeal();
        $po = $this->directPo($deal, $item, 'draft', 'AC184');
        $before = DB::table('purchase_orders')->where('po_id', $po->po_id)->first();
        $clientTerm = DB::table('payment_terms')->where('type', 'client')->value('id');

        foreach ([['payment_term_id' => $clientTerm], [], ['po_number' => 'PO-CHANGED']] as $body) {
            $this->actingAs($actor, 'sanctum')
                ->patchJson("/api/v1/order-tracking/purchase-orders/{$po->po_id}", $body)
                ->assertUnprocessable()
                ->assertJsonStructure(['message', 'errors']);
        }

        $this->assertEquals($before, DB::table('purchase_orders')->where('po_id', $po->po_id)->first());
    }

    public function test_ac185_changing_supplier_defaults_does_not_change_existing_pos(): void
    {
        [$actor, $deal, $item] = $this->approvedDeal();
        $supplier = $this->supplier('Changing Supplier', [
            'default_payment_term_id' => $this->supplierTerm('COD'),
        ]);
        $payload = $this->validCreatePayload($deal, $item);
        $payload['supplier_id'] = $supplier->supplier_id;
        unset($payload['payment_term_id']);
        $poId = $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $payload)
            ->assertCreated()
            ->json('po_id');

        $this->actingAs($actor, 'sanctum')
            ->patchJson("/api/v1/order-tracking/suppliers/{$supplier->supplier_id}", [
                'default_payment_term_id' => $this->supplierTerm('PREPAID'),
                'default_ewt' => true,
            ])
            ->assertOk();

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/order-tracking/purchase-orders/{$poId}/preview")
            ->assertOk()
            ->assertJsonPath('payment_term_id', $this->supplierTerm('COD'))
            ->assertJsonPath('ewt', false);
    }

    public function test_ac186_a_manager_creates_a_restock_po_without_a_deal(): void
    {
        $actor = $this->actor('dept_head');

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson(self::RESTOCK_URL, $this->validRestockPayload())
            ->assertCreated()
            ->assertJsonPath('source_type', 'restock')
            ->assertJsonPath('status', 'draft')
            ->assertJsonPath('deal_id', null)
            ->assertJsonPath('deal_number', null)
            ->assertJsonPath('salesperson_name', null)
            ->assertJsonPath('deal_remark', null)
            ->assertJsonPath('items.0.deal_item_id', null)
            ->assertJsonPath('encoded_by', $actor->id);
        $this->assertSame(self::PREVIEW_KEYS, array_keys($response->json()));

        $url = "/api/v1/order-tracking/purchase-orders/{$response->json('po_id')}";
        $this->actingAs($actor, 'sanctum')->getJson($url.'/preview')->assertOk();
        $this->actingAs($actor, 'sanctum')->patchJson($url, ['ewt' => true])
            ->assertOk()
            ->assertJsonPath('ewt', true);
        $this->assertDatabaseCount('stage_events', 0);

        // No stage assignment: a Sales employee must not see supplier costs.
        $this->actingAs($this->actor('employee'), 'sanctum')->getJson($url.'/preview')->assertForbidden();
    }

    public function test_ac187_restock_without_manager_approval_is_refused(): void
    {
        $this->postJson(self::RESTOCK_URL, $this->validRestockPayload())->assertUnauthorized();

        $employee = $this->actor('employee');
        StageAssignment::create(['user_id' => $employee->id, 'stage' => 'purchasing']);
        $this->actingAs($employee, 'sanctum')
            ->postJson(self::RESTOCK_URL, $this->validRestockPayload())
            ->assertForbidden();

        $this->assertDatabaseCount('purchase_orders', 0);
    }

    public function test_ac188_restock_required_fields(): void
    {
        $actor = $this->actor('super_admin');

        foreach (['supplier_id', 'items', 'items.0.product_id', 'items.0.quantity_ordered', 'items.0.unit_cost'] as $field) {
            $payload = $this->validRestockPayload();
            Arr::forget($payload, $field);
            $this->actingAs($actor, 'sanctum')
                ->postJson(self::RESTOCK_URL, $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors($field);
        }

        $this->assertDatabaseCount('purchase_orders', 0);
    }

    public function test_ac189_item_totals_are_computed_by_the_server(): void
    {
        $payload = $this->validRestockPayload();
        $payload['items'][0] = [
            ...$payload['items'][0],
            'quantity_ordered' => 3,
            'unit_cost' => '1250.50',
            'total' => '1.00',
        ];

        $this->actingAs($this->actor('super_admin'), 'sanctum')
            ->postJson(self::RESTOCK_URL, $payload)
            ->assertCreated()
            ->assertJsonPath('items.0.total', '3751.50')
            ->assertJsonPath('items.0.quantity_received', 0)
            ->assertJsonPath('total', '3751.50');
        $this->assertDatabaseHas('purchase_order_items', ['total' => '3751.50']);
    }

    public function test_ac189_an_item_total_too_large_to_store_is_rejected(): void
    {
        $payload = $this->validRestockPayload();
        $payload['items'][0]['quantity_ordered'] = 4000000000;
        $payload['items'][0]['unit_cost'] = '9999999999999.99';

        $this->actingAs($this->actor('super_admin'), 'sanctum')
            ->postJson(self::RESTOCK_URL, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.unit_cost');

        [$actor, $deal, $item] = $this->approvedDeal();
        $payload = $this->validCreatePayload($deal, $item);
        $payload['items'][0]['unit_cost'] = '1e300';
        $this->actingAs($actor, 'sanctum')
            ->postJson($this->createUrl($deal), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.unit_cost');

        $this->assertDatabaseCount('purchase_orders', 0);
    }

    /**
     * @return array{User, Deal, object}
     */
    private function approvedDeal(): array
    {
        $actor = $this->actor('super_admin');
        $deal = $this->deal('in_progress');
        $item = $this->item($deal);
        $this->approvedReview($deal, $actor);

        return [$actor, $deal, $item];
    }

    private function validRestockPayload(): array
    {
        return [
            'po_number' => 'PO-RESTOCK',
            'supplier_id' => $this->supplier()->supplier_id,
            'items' => [[
                'product_id' => $this->product()->product_id,
                'quantity_ordered' => 5,
                'unit_cost' => '10.00',
            ]],
        ];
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
            'supplier_id' => $this->supplier()->supplier_id,
            'payment_term_id' => DB::table('payment_terms')
                ->where('type', 'supplier')
                ->where('is_active', true)
                ->value('id'),
            'status' => $status,
        ]);

        $po->items()->create([
            'deal_item_id' => $item->deal_item_id,
            'product_id' => $this->product()->product_id,
            'description' => $item->product_name,
            'quantity_ordered' => $item->quantity,
            'unit_cost' => $unitCost,
            'total' => number_format($item->quantity * (float) $unitCost, 2, '.', ''),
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
            'supplier_id' => $this->supplier()->supplier_id,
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
