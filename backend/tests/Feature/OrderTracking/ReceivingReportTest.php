<?php

namespace Tests\Feature\OrderTracking;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\Delivery;
use App\Models\OrderTracking\ItemSerial;
use App\Models\OrderTracking\Product;
use App\Models\OrderTracking\PurchaseOrder;
use App\Models\OrderTracking\ReceivingReport;
use App\Models\OrderTracking\StageAssignment;
use App\Models\OrderTracking\StageEvent;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\OrderTrackingLookupSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ReceivingReportTest extends TestCase
{
    use CreatesCatalog;
    use CreatesStageHeads;
    use HandlesDeals;
    use RefreshDatabase;

    private const URL = '/api/v1/order-tracking';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);
        Storage::fake('local');
    }

    public function test_ac210_saving_a_report_changes_no_po_stage_or_stock(): void
    {
        $this->actingAsStage('inventory');
        [$deal, $po, $product] = $this->dealPo(5);

        $this->receive($po, 3, ['post' => false, 'supplier_invoice_number' => 'SSI-1'])
            ->assertCreated()
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('supplier_invoice_number', 'SSI-1')
            ->assertJsonPath('posted_at', null)
            ->assertJsonPath('posted_by', null)
            ->assertJsonPath('po_status', 'generated')
            ->assertJsonPath('stages.inventory', 'in_progress');

        $this->assertSame('generated', $po->refresh()->status);
        $this->assertSame(0, $po->items()->first()->quantity_received);
        $this->assertSame(0, $product->refresh()->quantity_on_hand);
        $this->assertSame(['rr.started'], $this->events($deal));
        $this->getJson(self::URL."/purchase-orders/lookup/{$po->po_number}")
            ->assertOk()
            ->assertJsonPath('items.0.quantity_open', 5)
            ->assertJsonPath('active_report.items.0.quantity_received', 3);
    }

    public function test_ac211_a_po_has_at_most_one_active_report(): void
    {
        $this->actingAsStage('inventory');
        [$deal, $po, $product] = $this->dealPo(5);
        $this->receive($po, 1, ['post' => false])->assertCreated();

        foreach ([true, false] as $post) {
            $this->receive($po, 1, ['post' => $post])
                ->assertUnprocessable()
                ->assertJsonPath('check_name', 'NoActiveReport');
        }

        $this->assertDatabaseCount('receiving_reports', 1);
        $this->assertSame(0, $product->refresh()->quantity_on_hand);
        $this->assertSame(['rr.started', 'check.failed', 'check.failed'], $this->events($deal));
    }

    public function test_ac212_editing_an_active_report_replaces_its_contents(): void
    {
        $this->actingAsStage('inventory');
        [$deal, $po] = $this->dealPo(5);
        $rrId = $this->receive($po, 2, ['post' => false], ['serials' => ['S-KEEP', 'S-DROP']])->json('rr_id');

        $this->patchJson(self::URL."/receiving-reports/{$rrId}", [
            'dr_number' => 'DR-9',
            'supplier_invoice_number' => 'SSI-9',
            'items' => [[
                'po_item_id' => $po->items()->value('po_item_id'),
                'quantity' => 4,
                'unit_cost' => '51.25',
                'serials' => ['S-KEEP', 'S-NEW'],
            ]],
        ])
            ->assertOk()
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('dr_number', 'DR-9')
            ->assertJsonPath('supplier_invoice_number', 'SSI-9')
            ->assertJsonPath('items.0.quantity_received', 4)
            ->assertJsonPath('items.0.unit_cost', '51.25')
            ->assertJsonPath('items.0.total', '205.00')
            ->assertJsonPath('items.0.serials', ['S-KEEP', 'S-NEW']);

        $this->assertDatabaseCount('receiving_report_items', 1);
        $this->assertDatabaseMissing('item_serials', ['serial_number' => 'S-DROP']);
        $this->assertSame(['rr.started'], $this->events($deal));
    }

    public function test_ac213_posting_an_active_report_finishes_the_receipt(): void
    {
        $actor = $this->actingAsStage('inventory');
        [$deal, $po, $product] = $this->dealPo(5);
        $rrId = $this->receive($po, 5, ['post' => false], ['serials' => ['S-1']])->json('rr_id');

        $response = $this->postJson(self::URL."/receiving-reports/{$rrId}/post")
            ->assertOk()
            ->assertJsonPath('status', 'posted')
            ->assertJsonPath('posted_by', $actor->id)
            ->assertJsonPath('po_status', 'received')
            ->assertJsonPath('stages.inventory', 'ready')
            ->assertJsonPath('items.0.serials', ['S-1']);

        $this->assertNotNull($response->json('posted_at'));
        $this->assertSame(5, $product->refresh()->quantity_on_hand);
        $this->assertSame(5, $po->items()->first()->quantity_received);
        $this->assertSame(['rr.started', 'rr.generated'], $this->events($deal));
    }

    public function test_ac214_a_final_report_cannot_be_edited_or_posted(): void
    {
        $this->actingAsStage('inventory');
        [$deal, $po, $product] = $this->dealPo(5);
        $rrId = $this->receive($po, 2)->assertCreated()->json('rr_id');
        $events = $this->events($deal);

        $this->patchJson(self::URL."/receiving-reports/{$rrId}", [
            'items' => [['po_item_id' => $po->items()->value('po_item_id'), 'quantity' => 1]],
        ])->assertUnprocessable()->assertJsonPath('check_name', 'ReportActive');
        $this->postJson(self::URL."/receiving-reports/{$rrId}/post")
            ->assertUnprocessable()
            ->assertJsonPath('check_name', 'ReportActive');

        $this->assertSame(2, $product->refresh()->quantity_on_hand);
        $this->assertSame($events, $this->events($deal));
    }

    public function test_ac215_partial_receipts_add_stock_as_they_arrive(): void
    {
        $this->actingAsStage('inventory');
        [, $po, $product] = $this->dealPo(10);

        $first = $this->receive($po, 4)->assertCreated()->assertJsonPath('status', 'partial')->json('rr_id');
        $this->assertSame(4, $product->refresh()->quantity_on_hand);

        $this->receive($po, 6)->assertCreated()->assertJsonPath('status', 'posted');
        $this->assertSame(10, $product->refresh()->quantity_on_hand);
        $this->assertSame('partial', ReceivingReport::findOrFail($first)->status);
    }

    public function test_ac216_matching_costs_give_no_warning(): void
    {
        $this->actingAsStage('inventory');
        [$deal, $po] = $this->dealPo(4);

        foreach ([[], ['unit_cost' => 50]] as $cost) {
            $this->receive($po, 2, [], $cost)
                ->assertCreated()
                ->assertJsonPath('items.0.unit_cost', '50.00')
                ->assertJsonPath('items.0.total', '100.00')
                ->assertJsonPath('warnings', []);
        }
        $this->assertNotContains('rr.cost_mismatch', $this->events($deal));
    }

    public function test_ac217_a_different_supplier_cost_is_reported_to_purchasing(): void
    {
        $this->actingAsStage('inventory');
        [$deal, $po, $product] = $this->dealPo(2);

        $this->receive($po, 2, [], ['unit_cost' => '55.50'])
            ->assertCreated()
            ->assertJsonPath('warnings.0.code', 'cost_mismatch')
            ->assertJsonPath('items.0.total', '111.00');

        $this->assertSame(2, $product->refresh()->quantity_on_hand);
        $item = $po->items()->first();
        $this->assertSame('50.00', $item->unit_cost);
        $event = StageEvent::where('event_type', 'rr.cost_mismatch')->sole();
        $this->assertSame('purchasing', $event->stage);
        $this->assertEquals([[
            'po_item_id' => $item->po_item_id,
            'po_unit_cost' => '50.00',
            'received_unit_cost' => '55.50',
        ]], $event->payload['items']);

        $types = $this->getJson(self::URL."/deals/{$deal->deal_id}/timeline")->assertOk()->json('data.timeline.*.type');
        $this->assertContains('rr.cost_mismatch', $types);
    }

    public function test_ac218_invalid_costs_are_structural_errors(): void
    {
        $this->actingAsStage('inventory');
        [$deal, $po] = $this->dealPo(5);

        foreach ([0, -1, '1.234', '9999999999999.99'] as $cost) {
            $this->receive($po, 5, [], ['unit_cost' => $cost])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('items.0.unit_cost');
        }
        $this->assertDatabaseCount('receiving_reports', 0);
        $this->assertSame([], $this->events($deal));
    }

    public function test_ac219_confirming_a_delivery_removes_the_deals_stock(): void
    {
        $this->actingAsStage('inventory');
        [$deal, $po, $product] = $this->dealPo(3);
        $this->receive($po, 3)->assertCreated();
        Product::whereKey($product->product_id)->increment('quantity_on_hand', 7);
        $other = $this->product('Untouched');
        Product::whereKey($other->product_id)->increment('quantity_on_hand', 2);

        $this->deliver($deal);

        $this->assertSame(7, $product->refresh()->quantity_on_hand);
        $this->assertSame(2, $other->refresh()->quantity_on_hand);
    }

    public function test_ac220_available_stock_leaves_out_units_for_open_deals(): void
    {
        $this->actingAsStage('inventory');
        [$deal, $po, $product] = $this->dealPo(3);
        $this->receive($po, 3)->assertCreated();
        $this->receive($this->restockPo($product, 4), 4)->assertCreated();

        $this->assertStock($product, 7, 4);
        $this->deliver($deal);
        $this->actingAsStage('inventory');
        $this->assertStock($product, 4, 4);
    }

    public function test_ac221_only_managers_generate_restock_pos(): void
    {
        $po = $this->restockPo($this->product(), 4, 'draft');

        $this->actingAsStage('purchasing');
        $this->postJson(self::URL."/purchase-orders/{$po->po_id}/generate")->assertForbidden();
        $this->assertSame('draft', $po->refresh()->status);

        $this->actingAs($this->stageHead('purchasing'), 'sanctum');
        $this->postJson(self::URL."/purchase-orders/{$po->po_id}/generate")
            ->assertOk()
            ->assertJsonPath('status', 'generated')
            ->assertJsonPath('stages', null);
        $this->postJson(self::URL."/purchase-orders/{$po->po_id}/generate")
            ->assertUnprocessable()
            ->assertJsonPath('check_name', 'PoLocked');
        $this->assertDatabaseCount('stage_events', 0);
    }

    public function test_ac222_restock_pos_are_received_without_a_deal(): void
    {
        $product = $this->product();
        $po = $this->restockPo($product, 2);

        $this->actingAsStage('purchasing');
        $this->getJson(self::URL."/purchase-orders/lookup/{$po->po_number}")->assertForbidden();
        $this->receive($po, 2)->assertForbidden();

        $this->actingAsStage('inventory');
        $this->getJson(self::URL."/purchase-orders/lookup/{$po->po_number}")
            ->assertOk()
            ->assertJsonPath('deal_id', null)
            ->assertJsonPath('deal_number', null);
        $this->receive($po, 3)->assertUnprocessable()->assertJsonPath('check_name', 'Quantity');
        $this->receive($po, 2, [], ['serials' => ['R-1', 'R-2'], 'unit_cost' => '60.00'])
            ->assertCreated()
            ->assertJsonPath('status', 'posted')
            ->assertJsonPath('po_status', 'received')
            ->assertJsonPath('deal_id', null)
            ->assertJsonPath('stages', null)
            ->assertJsonPath('warnings.0.code', 'cost_mismatch');

        $this->assertSame(2, $product->refresh()->quantity_on_hand);
        $this->assertSame([null, null], ItemSerial::pluck('deal_id')->all());
        $this->assertDatabaseCount('stage_events', 0);
    }

    public function test_ac223_lists_the_reports_of_a_deal(): void
    {
        $this->actingAsStage('inventory');
        [$deal, $po] = $this->dealPo(5);
        $this->receive($po, 2)->assertCreated();
        $this->receive($po, 1, ['post' => false])->assertCreated();
        [, $otherPo] = $this->dealPo(1);
        $this->receive($otherPo, 1)->assertCreated();

        $response = $this->getJson(self::URL."/deals/{$deal->deal_id}/receiving-reports")->assertOk();
        $this->assertSame(['partial', 'active'], $response->json('data.*.status'));
        $this->assertSame(
            ['rr_id', 'rr_number', 'po_id', 'po_number', 'deal_id', 'dr_number', 'supplier_invoice_number', 'status', 'posted_by', 'posted_at', 'items'],
            array_keys($response->json('data.0')),
        );

        $this->actingAs($this->user('employee'), 'sanctum');
        $this->getJson(self::URL."/deals/{$deal->deal_id}/receiving-reports")->assertForbidden();
    }

    public function test_ac224_lists_one_row_per_unit_of_a_product(): void
    {
        $this->actingAsStage('inventory');
        [$deal, $po, $product] = $this->dealPo(2);
        $this->receive($po, 2, [], ['serials' => ['U-1', 'U-2']])->assertCreated();
        $this->deliver($deal);

        $this->actingAsStage('inventory');
        $restock = $this->restockPo($product, 3);
        $this->receive($restock, 1, [], ['serials' => ['U-3']])->assertCreated();
        $this->receive($restock, 1, ['post' => false], ['serials' => ['U-4']])->assertCreated();

        $units = $this->getJson(self::URL."/products/{$product->product_id}/units")->assertOk();
        $this->assertSame(['U-3', 'U-2', 'U-1'], $units->json('data.*.serial_number'));
        $this->assertSame(['in_stock', 'delivered', 'delivered'], $units->json('data.*.status'));
        $this->assertSame([null, $deal->deal_number, $deal->deal_number], $units->json('data.*.deal_number'));
    }

    private function user(string $role): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $role)->value('role_id'),
            'status' => 'active',
        ]);
    }

    private function actingAsStage(string $stage): User
    {
        $user = $this->user('employee');
        StageAssignment::create(['user_id' => $user->id, 'stage' => $stage]);
        $this->handleStage($user, $stage);
        $this->actingAs($user, 'sanctum');

        return $user;
    }

    /**
     * @return array{Deal, PurchaseOrder, Product}
     */
    private function dealPo(int $quantity): array
    {
        $deal = Deal::create([
            'deal_number' => 'RR Deal '.uniqid(),
            'bitrix_client_ref' => 'rr-client',
            'status' => 'active',
            'imported_at' => now(),
        ]);
        foreach (['accounting', 'purchasing', 'inventory', 'technical', 'invoice', 'delivery', 'collection'] as $index => $stage) {
            $deal->stages()->create([
                'stage' => $stage,
                'status' => $index < 2 ? 'done' : ($index === 2 ? 'in_progress' : 'not_started'),
            ]);
        }
        $item = $deal->items()->create(['product_name' => 'Unit', 'quantity' => $quantity, 'unit_price' => '100.00']);
        $product = $this->product();

        return [$deal, $this->po($product, $quantity, [
            'deal_id' => $deal->deal_id,
            'source_type' => 'customer_order',
            'status' => 'generated',
        ], $item->deal_item_id), $product];
    }

    private function restockPo(Product $product, int $quantity, string $status = 'generated'): PurchaseOrder
    {
        return $this->po($product, $quantity, ['source_type' => 'restock', 'status' => $status]);
    }

    private function po(Product $product, int $quantity, array $attributes, ?int $dealItemId = null): PurchaseOrder
    {
        $po = PurchaseOrder::create([
            'po_number' => 'PO-'.uniqid(),
            'supplier_id' => $this->supplier()->supplier_id,
            ...$attributes,
        ]);
        $po->items()->create([
            'deal_item_id' => $dealItemId,
            'product_id' => $product->product_id,
            'description' => $product->description,
            'quantity_ordered' => $quantity,
            'unit_cost' => '50.00',
            'total' => number_format($quantity * 50, 2, '.', ''),
        ]);

        return $po;
    }

    private function receive(PurchaseOrder $po, int $quantity, array $header = [], array $item = []): TestResponse
    {
        return $this->postJson(self::URL.'/receiving-reports', [
            'po_number' => $po->po_number,
            ...$header,
            'items' => [['po_item_id' => $po->items()->value('po_item_id'), 'quantity' => $quantity, ...$item]],
        ]);
    }

    private function deliver(Deal $deal): void
    {
        $deal->stages()->where('stage', 'delivery')->update(['status' => 'in_progress']);
        $delivery = Delivery::create([
            'deal_id' => $deal->deal_id,
            'schedule_date' => '2026-12-21',
            'slot' => 'AM',
            'address' => 'Sample address',
            'personnel' => 'Sample crew',
            'status' => 'scheduled',
        ]);
        $this->actingAsStage('delivery');
        $this->post(self::URL."/deliveries/{$delivery->delivery_id}/confirm", [
            'proof_photo' => UploadedFile::fake()->image('proof.png'),
        ], ['Accept' => 'application/json'])->assertOk();
    }

    private function assertStock(Product $product, int $onHand, int $available): void
    {
        $this->getJson(self::URL.'/products?q='.$product->item_code)
            ->assertOk()
            ->assertJsonPath('data.0.quantity_on_hand', $onHand)
            ->assertJsonPath('data.0.quantity_available', $available);
    }

    /**
     * @return list<string>
     */
    private function events(Deal $deal): array
    {
        return StageEvent::where('deal_id', $deal->deal_id)->orderBy('event_id')->pluck('event_type')->all();
    }
}
