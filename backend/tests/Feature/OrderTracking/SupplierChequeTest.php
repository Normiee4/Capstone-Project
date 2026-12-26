<?php

namespace Tests\Feature\OrderTracking;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\PurchaseOrder;
use App\Models\OrderTracking\StageAssignment;
use App\Models\OrderTracking\StageEvent;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\OrderTrackingLookupSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SupplierChequeTest extends TestCase
{
    use CreatesCatalog;
    use CreatesStageHeads;
    use HandlesDeals;
    use RefreshDatabase;

    private const CHEQUE_KEYS = [
        'cheque_id', 'po_id', 'po_number', 'cheque_number', 'cheque_date', 'bank', 'payee', 'amount',
        'created_by', 'created_at',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);
    }

    public function test_ac293_cheques_are_capped_at_the_po_total(): void
    {
        $actor = $this->purchaser();
        $po = $this->po($this->deal(), 'generated', '10000.00');

        $first = $this->makeCheque($actor, $po, ['amount' => '6000.00', 'bank' => 'BDO'])
            ->assertCreated()
            ->assertJsonPath('payee', 'Cheque Supplier')
            ->assertJsonPath('po_number', $po->po_number)
            ->assertJsonPath('amount', '6000.00')
            ->assertJsonPath('bank', 'BDO')
            ->assertJsonPath('cheque_date', '2026-12-21')
            ->assertJsonPath('created_by.id', $actor->id);
        $this->assertSame(self::CHEQUE_KEYS, array_keys($first->json()));

        $this->makeCheque($actor, $po, ['amount' => '4000.00', 'cheque_number' => 'CHQ-2'])->assertCreated();
        $this->makeCheque($actor, $po, ['amount' => '0.01', 'cheque_number' => 'CHQ-3'])
            ->assertUnprocessable()
            ->assertJsonPath('check_name', 'ChequeAmount');

        $this->assertDatabaseCount('supplier_cheques', 2);
        $events = StageEvent::where('deal_id', $po->deal_id)->where('stage', 'purchasing');
        $this->assertSame(2, (clone $events)->where('event_type', 'cheque.created')->count());
        $this->assertSame(1, (clone $events)->where('event_type', 'check.failed')->count());
        $this->assertEquals(
            ['cheque_id' => $first->json('cheque_id'), 'amount' => '6000.00'],
            (clone $events)->where('event_type', 'cheque.created')->orderBy('event_id')->first()->payload,
        );

        $list = $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/order-tracking/purchase-orders/{$po->po_id}/cheques")
            ->assertOk();
        $this->assertSame(['6000.00', '4000.00'], array_column($list->json('data'), 'amount'));
    }

    public function test_ac294_only_generated_or_received_pos_take_cheques(): void
    {
        $actor = $this->purchaser();

        foreach (['draft', 'superseded', 'cancelled'] as $status) {
            $po = $this->po($this->deal(), $status, '1000.00');
            $this->makeCheque($actor, $po)
                ->assertUnprocessable()
                ->assertJsonPath('check_name', 'PoChequeable');
        }

        foreach (['partially_received', 'received'] as $status) {
            $this->makeCheque($actor, $this->po($this->deal(), $status, '1000.00'))->assertCreated();
        }

        $this->assertDatabaseCount('supplier_cheques', 2);
    }

    public function test_ac295_cheques_need_purchasing_access_or_a_manager_for_restock(): void
    {
        $dealPo = $this->po($this->deal(), 'generated', '1000.00');
        $restockPo = $this->po(null, 'generated', '1000.00');

        $this->postJson("/api/v1/order-tracking/purchase-orders/{$dealPo->po_id}/cheques", $this->chequeData())
            ->assertUnauthorized();
        $this->makeCheque($this->actor('employee'), $dealPo)->assertForbidden();
        $this->makeCheque($this->purchaser(), $restockPo)->assertForbidden();
        $this->actingAs($this->actor('employee'), 'sanctum')
            ->getJson("/api/v1/order-tracking/purchase-orders/{$dealPo->po_id}/cheques")
            ->assertForbidden();

        $this->assertDatabaseCount('supplier_cheques', 0);
        $this->assertDatabaseCount('stage_events', 0);

        $this->makeCheque($this->stageHead('purchasing'), $restockPo)->assertCreated();
        $this->assertDatabaseCount('stage_events', 0);
    }

    public function test_ac296_print_gives_the_amount_in_words(): void
    {
        $actor = $this->purchaser();
        $po = $this->po($this->deal(), 'generated', '2000000.00');
        $small = $this->makeCheque($actor, $po, ['amount' => '12345.50'])->json('cheque_id');
        $large = $this->makeCheque($actor, $po, ['amount' => '1000000.00'])->json('cheque_id');

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/order-tracking/cheques/{$small}/print")
            ->assertOk()
            ->assertJsonPath('cheque_id', $small)
            ->assertJsonPath('payee', 'Cheque Supplier')
            ->assertJsonPath('amount_in_words', 'TWELVE THOUSAND THREE HUNDRED FORTY-FIVE PESOS AND 50/100 ONLY');
        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/order-tracking/cheques/{$large}/print")
            ->assertOk()
            ->assertJsonPath('amount_in_words', 'ONE MILLION PESOS AND 00/100 ONLY');

        $this->actingAs($this->actor('employee'), 'sanctum')
            ->getJson("/api/v1/order-tracking/cheques/{$small}/print")
            ->assertForbidden();
    }

    public function test_ac293_invalid_cheque_fields_return_validation_errors(): void
    {
        $actor = $this->purchaser();
        $po = $this->po($this->deal(), 'generated', '1000.00');

        foreach ([
            ['cheque_number' => ''],
            ['cheque_number' => str_repeat('9', 51)],
            ['cheque_date' => '21-12-2026'],
            ['amount' => '0'],
            ['amount' => '1.234'],
            ['bank' => str_repeat('B', 101)],
        ] as $override) {
            $this->makeCheque($actor, $po, $override)
                ->assertUnprocessable()
                ->assertJsonValidationErrors(array_keys($override));
        }

        $this->assertDatabaseCount('supplier_cheques', 0);
    }

    private function makeCheque(User $actor, PurchaseOrder $po, array $override = []): TestResponse
    {
        return $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/purchase-orders/{$po->po_id}/cheques", $this->chequeData($override));
    }

    private function chequeData(array $override = []): array
    {
        return array_merge([
            'cheque_number' => 'CHQ-1',
            'cheque_date' => '2026-12-21',
            'amount' => '100.00',
        ], $override);
    }

    private function actor(string $roleName): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $roleName)->value('role_id'),
            'status' => 'active',
        ]);
    }

    private function purchaser(): User
    {
        $actor = $this->actor('employee');
        StageAssignment::create(['user_id' => $actor->id, 'stage' => 'purchasing']);

        return $this->handleStage($actor, 'purchasing');
    }

    private function deal(): Deal
    {
        $deal = Deal::create([
            'deal_number' => 'Cheque Deal '.uniqid(),
            'bitrix_client_ref' => 'cheque-client-'.uniqid(),
            'status' => 'active',
            'imported_at' => now(),
        ]);

        $deal->stages()->createMany([
            ['stage' => 'accounting', 'status' => 'done'],
            ['stage' => 'purchasing', 'status' => 'done'],
            ['stage' => 'inventory', 'status' => 'in_progress'],
        ]);

        return $deal;
    }

    private function po(?Deal $deal, string $status, string $total): PurchaseOrder
    {
        $po = PurchaseOrder::create([
            'deal_id' => $deal?->deal_id,
            'po_number' => 'PO-CHQ-'.uniqid(),
            'source_type' => $deal === null ? 'restock' : 'customer_order',
            'supplier_id' => $this->supplier('Cheque Supplier')->supplier_id,
            'payment_term_id' => DB::table('payment_terms')->where('type', 'supplier')->value('id'),
            'status' => $status,
        ]);

        $po->items()->create([
            'product_id' => $this->product()->product_id,
            'description' => 'Cheque Widget',
            'quantity_ordered' => 1,
            'unit_cost' => $total,
            'total' => $total,
        ]);

        return $po;
    }
}
