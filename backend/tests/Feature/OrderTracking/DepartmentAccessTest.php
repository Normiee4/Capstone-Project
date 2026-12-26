<?php

namespace Tests\Feature\OrderTracking;

use App\Events\DealStageCompleted;
use App\Events\TrackingActionCompleted;
use App\Models\Department;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealStage;
use App\Models\OrderTracking\StageAssignment;
use App\Models\OrderTracking\StageEvent;
use App\Models\Role;
use App\Models\User;
use App\Support\Action;
use Carbon\Carbon;
use Database\Seeders\DepartmentAndUserSeeder;
use Database\Seeders\OrderTrackingLookupSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * v7.2 department access and head sign-off (spec/OrderTracking/department-access.md).
 */
class DepartmentAccessTest extends TestCase
{
    use HandlesDeals;
    use RefreshDatabase;

    private const STAGES = [
        'lead_crm', 'accounting', 'purchasing', 'inventory', 'technical', 'invoice', 'delivery', 'collection',
    ];

    /** @var array<string, Department> */
    private array $departments = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_ac314_seeded_departments_own_their_stage(): void
    {
        $this->seed(DepartmentAndUserSeeder::class);

        $stages = Department::query()->pluck('stage', 'department_name')->all();

        $this->assertSame('lead_crm', $stages['Lead CRM']);
        $this->assertSame('accounting', $stages['Accounting']);
        $this->assertSame('purchasing', $stages['Purchasing']);
        $this->assertSame('inventory', $stages['Inventory']);
        $this->assertSame('technical', $stages['Technical']);
        $this->assertSame('invoice', $stages['Invoicing']);
        $this->assertSame('delivery', $stages['Delivery']);
        $this->assertSame('collection', $stages['Collection']);

        $this->expectException(QueryException::class);
        Department::factory()->create(['stage' => 'accounting']);
    }

    public function test_au13_ac315_a_head_acts_only_on_their_department_stage(): void
    {
        $head = $this->deptHead('accounting');
        $deal = $this->deal(['accounting' => 'done', 'purchasing' => 'ready']);

        foreach ([Action::TRACKING_ACT, Action::TRACKING_STAGE_APPROVE, Action::TRACKING_STAGE_MOVE] as $action) {
            $this->assertTrue($head->hasAction($action, $this->stage($deal, 'accounting')), $action);
            $this->assertFalse($head->hasAction($action, $this->stage($deal, 'purchasing')), $action);
        }

        $this->move($head, $deal, 'purchasing')->assertForbidden();
        $this->assertSame('ready', $this->statusOf($deal, 'purchasing'));
        $this->assertSame(0, StageEvent::query()->where('deal_id', $deal->deal_id)->count());
    }

    public function test_ac316_a_head_moves_their_ready_stage(): void
    {
        $head = $this->deptHead('accounting');
        $deal = $this->deal(['accounting' => 'ready']);
        $this->review($deal, $head);

        $this->move($head, $deal, 'accounting')->assertOk()->assertJsonPath('next_stage', 'purchasing');

        $this->assertSame('done', $this->statusOf($deal, 'accounting'));
        $this->assertSame('in_progress', $this->statusOf($deal, 'purchasing'));
    }

    public function test_au15_ac317_an_assigned_employee_works_but_never_decides(): void
    {
        $employee = $this->employee('accounting');
        $deal = $this->deal(['accounting' => 'in_progress']);

        $this->assertTrue($employee->hasAction(Action::TRACKING_ACT, $this->stage($deal, 'accounting')));
        $this->assertFalse($employee->hasAction(Action::TRACKING_STAGE_APPROVE, $this->stage($deal, 'accounting')));
        $this->assertFalse($employee->hasAction(Action::TRACKING_STAGE_MOVE, $this->stage($deal, 'accounting')));

        $this->actingAs($employee, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/accounting/unpaid-deals")
            ->assertOk();

        foreach (['approve', 'hold', 'return'] as $decision) {
            $this->actingAs($employee, 'sanctum')
                ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/accounting/{$decision}", ['reason' => 'Synthetic reason'])
                ->assertForbidden();
        }

        $this->setStatus($deal, 'accounting', 'ready');
        $this->move($employee, $deal, 'accounting')->assertForbidden();
        $this->assertSame('ready', $this->statusOf($deal, 'accounting'));
    }

    public function test_ac318_an_unassigned_employee_cannot_work(): void
    {
        $employee = $this->employee('accounting', assigned: false);
        $deal = $this->deal(['accounting' => 'in_progress']);

        $this->actingAs($employee, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/accounting/unpaid-deals")
            ->assertForbidden();
    }

    public function test_ac319_only_the_technical_head_approves_technical_work(): void
    {
        $employee = $this->employee('technical');
        $head = $this->deptHead('technical');
        $deal = $this->deal(['inventory' => 'done', 'technical' => 'in_progress']);

        $this->actingAs($employee, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/technical/approve")
            ->assertForbidden();
        $this->assertSame('in_progress', $this->statusOf($deal, 'technical'));

        $this->actingAs($head, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/technical/approve")
            ->assertOk();
        $this->assertSame('ready', $this->statusOf($deal, 'technical'));
    }

    public function test_au14_ac320_a_super_admin_only_views(): void
    {
        $admin = $this->actor('super_admin');
        $deal = $this->deal(['accounting' => 'ready']);
        $this->review($deal, $this->deptHead('accounting'));

        foreach ([Action::TRACKING_ACT, Action::TRACKING_STAGE_APPROVE, Action::TRACKING_STAGE_MOVE] as $action) {
            $this->assertFalse($admin->hasAction($action, $this->stage($deal, 'accounting')), $action);
        }
        $this->assertFalse($admin->hasAction(Action::TRACKING_APPROVE_PROCESS));
        // Importing deals is registry work, so it stays.
        $this->assertTrue($admin->hasAction(Action::TRACKING_IMPORT_RETRY));

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/accounting/unpaid-deals")
            ->assertForbidden();
        $this->move($admin, $deal, 'accounting')->assertForbidden();
        $this->assertSame('ready', $this->statusOf($deal, 'accounting'));

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/order-tracking/deals')->assertOk();
        $this->actingAs($admin, 'sanctum')->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}")->assertOk();
    }

    public function test_ac321_permission_passes_then_the_chain_checks_the_data(): void
    {
        $head = $this->deptHead('purchasing');
        $deal = $this->deal(['accounting' => 'done', 'purchasing' => 'in_progress']);

        $this->move($head, $deal, 'purchasing')
            ->assertStatus(422)
            ->assertJsonPath('check_name', 'StageReady');
        $this->assertSame(1, $this->failedChecks($deal, 'purchasing'));
    }

    public function test_ac322_a_refused_move_writes_nothing(): void
    {
        $deal = $this->deal(['accounting' => 'done', 'purchasing' => 'in_progress']);

        $this->move($this->employee('purchasing'), $deal, 'purchasing')->assertForbidden();
        $this->assertSame(0, $this->failedChecks($deal, 'purchasing'));
    }

    public function test_au16_a_head_without_a_department_stage_acts_nowhere(): void
    {
        $deal = $this->deal(['accounting' => 'in_progress']);
        $noDepartment = $this->actor('dept_head');
        $noStage = $this->actor('dept_head', Department::factory()->create());

        foreach ([$noDepartment, $noStage] as $head) {
            foreach (self::STAGES as $stageKey) {
                $this->assertFalse($head->hasAction(Action::TRACKING_ACT, $this->stage($deal, $stageKey)));
            }
        }
    }

    public function test_ac323_full_payment_leaves_collection_ready(): void
    {
        $deal = $this->collectionDeal();
        $this->invoice($deal, '1000.00');
        Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);

        $this->pay($this->employee('collection'), $deal, '1000.00')
            ->assertCreated()
            ->assertJsonPath('collection.status', 'paid');

        $this->assertSame('ready', $this->statusOf($deal, 'collection'));
        $this->assertSame('active', $deal->fresh()->status);
        $this->assertFalse(StageEvent::query()->where('deal_id', $deal->deal_id)->where('event_type', 'collection.completed')->exists());
        Event::assertNotDispatched(DealStageCompleted::class);
    }

    public function test_ac324_the_collection_head_closes_a_ready_deal(): void
    {
        $head = $this->deptHead('collection');
        $deal = $this->collectionDeal('ready');
        $invoice = $this->invoice($deal, '1000.00');
        $this->insertPayment($invoice, '1000.00', $head);
        Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);

        $this->move($this->employee('collection'), $deal, 'collection')->assertForbidden();

        $this->move($head, $deal, 'collection')
            ->assertOk()
            ->assertJsonPath('stage', 'collection')
            ->assertJsonPath('next_stage', null);

        $stage = $this->stage($deal, 'collection');
        $this->assertSame('done', $stage->status);
        $this->assertNotNull($stage->completed_at);
        $this->assertSame('completed', $deal->fresh()->status);
        foreach (['collection.completed', 'stage.moved'] as $type) {
            $this->assertTrue(
                StageEvent::query()->where('deal_id', $deal->deal_id)->where('event_type', $type)->exists(),
                $type,
            );
        }
        Event::assertDispatchedTimes(DealStageCompleted::class, 1);
    }

    public function test_ac325_closing_an_unpaid_deal_fails_the_ready_check(): void
    {
        $head = $this->deptHead('collection');
        $deal = $this->collectionDeal();
        $this->invoice($deal, '1000.00');

        $this->move($head, $deal, 'collection')
            ->assertStatus(422)
            ->assertExactJson([
                'check_name' => 'StageReady',
                'reason' => 'Record full payment and the 2307 before closing the deal.',
            ]);
        $this->assertSame('active', $deal->fresh()->status);
        $this->assertSame(1, $this->failedChecks($deal, 'collection'));
    }

    public function test_ac326_a_head_lists_their_department_employees(): void
    {
        $head = $this->deptHead('inventory');
        $assigned = $this->employee('inventory');
        $unassigned = $this->employee('inventory', assigned: false);
        $this->employee('purchasing');

        $response = $this->actingAs($head, 'sanctum')
            ->getJson('/api/v1/order-tracking/stage-assignments')
            ->assertOk()
            ->assertJsonPath('stage', 'inventory');

        $rows = collect($response->json('data'))->keyBy('user_id');
        $this->assertCount(2, $rows);
        $this->assertSame(['user_id', 'name', 'assigned'], array_keys($rows->first()));
        $this->assertTrue($rows[$assigned->id]['assigned']);
        $this->assertFalse($rows[$unassigned->id]['assigned']);

        $this->actingAs($this->actor('super_admin'), 'sanctum')
            ->getJson('/api/v1/order-tracking/stage-assignments')
            ->assertUnprocessable();
        $this->actingAs($this->actor('super_admin'), 'sanctum')
            ->getJson('/api/v1/order-tracking/stage-assignments?department_id='.$this->departments['inventory']->department_id)
            ->assertOk()
            ->assertJsonPath('stage', 'inventory')
            ->assertJsonCount(2, 'data');

        $this->actingAs($assigned, 'sanctum')
            ->getJson('/api/v1/order-tracking/stage-assignments')
            ->assertForbidden();
    }

    public function test_ac327_a_head_assigns_only_their_own_employees(): void
    {
        $head = $this->deptHead('inventory');
        $employee = $this->employee('inventory', assigned: false);

        $this->assign($head, $employee, true)
            ->assertOk()
            ->assertExactJson(['user_id' => $employee->id, 'name' => $employee->name, 'assigned' => true]);
        $this->assertDatabaseHas('stage_assignments', ['user_id' => $employee->id, 'stage' => 'inventory']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'tracking.assignment.updated']);

        $this->assign($head, $employee, true)->assertOk();
        $this->assertSame(1, StageAssignment::query()->where('user_id', $employee->id)->count());

        $this->assign($head, $employee, false)->assertOk()->assertJsonPath('assigned', false);
        $this->assertDatabaseMissing('stage_assignments', ['user_id' => $employee->id]);

        $this->assign($head, $this->employee('purchasing', assigned: false), true)->assertForbidden();

        $noStage = $this->actor('employee', Department::factory()->create());
        $this->assign($this->actor('super_admin'), $noStage, true)->assertUnprocessable();

        $this->assign($head, $employee, 'yes')->assertUnprocessable()->assertJsonValidationErrors(['assigned']);
    }

    public function test_ac328_changing_department_removes_the_old_assignment(): void
    {
        $employee = $this->employee('inventory');
        $this->department('purchasing');

        $this->actingAs($this->actor('super_admin'), 'sanctum')
            ->putJson("/api/v1/users/{$employee->id}", [
                'name' => $employee->name,
                'email' => $employee->email,
                'department_id' => $this->departments['purchasing']->department_id,
            ])
            ->assertOk();

        $this->assertDatabaseMissing('stage_assignments', ['user_id' => $employee->id]);
    }

    public function test_ac329_my_stages_returns_what_the_user_may_do(): void
    {
        $head = $this->deptHead('inventory');
        $employee = $this->employee('inventory');

        $this->actingAs($head, 'sanctum')
            ->getJson('/api/v1/order-tracking/my-stages')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['stage' => 'inventory', 'can_act' => true, 'can_approve' => true, 'can_move' => true],
            ]]);

        $this->actingAs($employee, 'sanctum')
            ->getJson('/api/v1/order-tracking/my-stages')
            ->assertExactJson(['data' => [
                ['stage' => 'inventory', 'can_act' => true, 'can_approve' => false, 'can_move' => false],
            ]]);

        $this->actingAs($this->actor('super_admin'), 'sanctum')
            ->getJson('/api/v1/order-tracking/my-stages')
            ->assertExactJson(['data' => []]);
    }

    private function department(string $stageKey): Department
    {
        return $this->departments[$stageKey] ??= Department::factory()->create(['stage' => $stageKey]);
    }

    private function actor(string $roleName, ?Department $department = null): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $roleName)->value('role_id'),
            'department_id' => $department?->department_id,
            'status' => 'active',
        ]);
    }

    private function deptHead(string $stageKey): User
    {
        return $this->actor('dept_head', $this->department($stageKey));
    }

    private function employee(string $stageKey, bool $assigned = true): User
    {
        $employee = $this->actor('employee', $this->department($stageKey));
        if ($assigned) {
            StageAssignment::create(['user_id' => $employee->id, 'stage' => $stageKey]);
            $this->handleStage($employee, $stageKey);
        }

        return $employee;
    }

    /**
     * @param  array<string, string>  $statuses  stages not listed are not_started; lead_crm is done
     */
    private function deal(array $statuses): Deal
    {
        $deal = Deal::create([
            'deal_number' => 'Access Deal '.uniqid(),
            'bitrix_client_ref' => 'access-client-'.uniqid(),
            'client_name' => 'Access Client',
            'status' => 'active',
            'imported_at' => now(),
        ]);

        $deal->stages()->createMany(array_map(
            static fn (string $stageKey): array => [
                'stage' => $stageKey,
                'status' => $statuses[$stageKey] ?? ($stageKey === 'lead_crm' ? 'done' : 'not_started'),
            ],
            self::STAGES,
        ));

        return $deal;
    }

    private function collectionDeal(string $status = 'in_progress'): Deal
    {
        return $this->deal([
            'accounting' => 'done', 'purchasing' => 'done', 'inventory' => 'done', 'technical' => 'not_required',
            'invoice' => 'done', 'delivery' => 'done', 'collection' => $status,
        ]);
    }

    private function review(Deal $deal, User $by): void
    {
        DB::table('deal_reviews')->insert([
            'deal_id' => $deal->deal_id,
            'validated_by' => $by->id,
            'validated_at' => now(),
            'approved_by' => $by->id,
            'approved_at' => now(),
            'service_only' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function invoice(Deal $deal, string $total): object
    {
        $invoiceId = DB::table('sales_invoices')->insertGetId([
            'invoice_number' => 'SI-ACCESS-'.$deal->deal_id,
            'document_type' => 'si',
            'deal_id' => $deal->deal_id,
            'si_date' => '2026-12-01',
            'payment_mode_id' => $this->modeId('cash'),
            'vat_type_id' => DB::table('vat_types')->where('name', 'inclusive')->value('id'),
            'sale_category' => 'products',
            'gross' => $total,
            'vat_amount' => '0.00',
            'net' => $total,
            'withholding_amount' => '0.00',
            'total' => $total,
            'gross_profit' => '0.00',
            'status' => 'issued',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'invoice_id');

        return DB::table('sales_invoices')->where('invoice_id', $invoiceId)->first();
    }

    private function insertPayment(object $invoice, string $amount, User $by): void
    {
        DB::table('payments')->insert([
            'invoice_id' => $invoice->invoice_id,
            'deal_id' => $invoice->deal_id,
            'payment_mode_id' => $this->modeId('cash'),
            'amount' => $amount,
            'paid_at' => '2026-12-20',
            'recorded_by' => $by->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function modeId(string $name): int
    {
        return (int) DB::table('payment_modes')->where('name', $name)->value('id');
    }

    private function pay(User $actor, Deal $deal, string $amount): TestResponse
    {
        return $this->actingAs($actor, 'sanctum')->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/payments", [
            'amount' => $amount,
            'payment_mode_id' => $this->modeId('cash'),
            'paid_at' => '2026-12-20',
        ]);
    }

    private function move(User $actor, Deal $deal, string $stageKey): TestResponse
    {
        return $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/stages/{$stageKey}/move");
    }

    private function assign(User $actor, User $employee, mixed $assigned): TestResponse
    {
        return $this->actingAs($actor, 'sanctum')
            ->putJson("/api/v1/order-tracking/stage-assignments/{$employee->id}", ['assigned' => $assigned]);
    }

    private function stage(Deal $deal, string $stageKey): DealStage
    {
        return $deal->stages()->where('stage', $stageKey)->firstOrFail();
    }

    private function statusOf(Deal $deal, string $stageKey): string
    {
        return $this->stage($deal, $stageKey)->status;
    }

    private function setStatus(Deal $deal, string $stageKey, string $status): void
    {
        $deal->stages()->where('stage', $stageKey)->update(['status' => $status]);
    }

    private function failedChecks(Deal $deal, string $stageKey): int
    {
        return StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', $stageKey)
            ->where('event_type', 'check.failed')
            ->count();
    }
}
