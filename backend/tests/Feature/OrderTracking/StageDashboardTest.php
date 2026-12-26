<?php

namespace Tests\Feature\OrderTracking;

use App\Models\Department;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\StageAssignment;
use App\Models\OrderTracking\StageEvent;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\OrderTrackingLookupSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Stage dashboards on the workspace Overview (dashboards.md, v7.4).
 */
class StageDashboardTest extends TestCase
{
    use CreatesStageHeads;
    use RefreshDatabase;

    private const STAGES = [
        'lead_crm',
        'accounting',
        'purchasing',
        'inventory',
        'technical',
        'invoice',
        'delivery',
        'collection',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-26 09:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_ac331_head_counts_open_and_sign_off_deals_apart_and_skips_cancelled(): void
    {
        $head = $this->stageHead('accounting');
        $this->deal(['accounting' => 'in_progress'], startedDaysAgo: 1);
        $this->deal(['accounting' => 'returned'], startedDaysAgo: 1);
        $this->deal(['accounting' => 'ready'], startedDaysAgo: 1);
        $this->deal(['accounting' => 'in_progress'], startedDaysAgo: 1, status: 'cancelled');

        $response = $this->dashboard($head)->assertOk();

        $this->assertSame('dept_head', $response->json('role'));
        $this->assertSame('accounting', $response->json('stage'));
        $this->assertNull($response->json('assigned'));
        $this->assertSame(30, $response->json('period.days'));
        $this->assertSame(['open', 'sign_off', 'cycle_time', 'moved'], array_column($response->json('kpis'), 'key'));
        $this->assertSame(2, $this->kpi($response, 'open')['value']);
        $this->assertSame(1, $this->kpi($response, 'sign_off')['value']);
    }

    public function test_ac332_validated_accounting_deal_waits_for_the_head_unless_on_hold(): void
    {
        $head = $this->stageHead('accounting');
        $validated = $this->deal(['accounting' => 'in_progress'], startedDaysAgo: 1);
        $held = $this->deal(['accounting' => 'in_progress'], startedDaysAgo: 1);
        $this->review($validated, $head);
        $this->review($held, $head, held: true);

        $response = $this->dashboard($head)->assertOk();

        $this->assertSame(1, $this->kpi($response, 'sign_off')['value']);
        $this->assertSame(1, $this->kpi($response, 'open')['value']);
    }

    public function test_ac333_oldest_open_deal_past_target_raises_the_alert(): void
    {
        $head = $this->stageHead('purchasing');
        $this->deal(['purchasing' => 'in_progress'], startedDaysAgo: 3, stage: 'purchasing');

        $open = $this->kpi($this->dashboard($head)->assertOk(), 'open');

        $this->assertSame('Oldest has waited 3 days', $open['detail']);
        $this->assertTrue($open['alert']);
    }

    public function test_ac334_moved_and_cycle_time_compare_with_the_previous_period(): void
    {
        $head = $this->stageHead('inventory');
        $recent = $this->deal(['inventory' => 'done']);
        $older = $this->deal(['inventory' => 'done']);
        $this->stageTimes($recent, 'inventory', now()->subDays(10)->subHours(6), now()->subDays(10));
        $this->stageTimes($older, 'inventory', now()->subDays(40)->subHours(30), now()->subDays(40));

        $response = $this->dashboard($head)->assertOk();
        $moved = $this->kpi($response, 'moved');
        $cycle = $this->kpi($response, 'cycle_time');

        $this->assertSame(1, $moved['value']);
        $this->assertSame(1, $moved['previous']);
        $this->assertEquals(6.0, $cycle['value']);
        $this->assertEquals(30.0, $cycle['previous']);
        $this->assertFalse($cycle['alert']);
    }

    public function test_ac335_collection_head_sees_unpaid_overdue_and_collected_money(): void
    {
        $head = $this->stageHead('collection');
        $overdue = $this->invoice($this->deal(['collection' => 'in_progress']), '500.00', '2026-12-01', '7 DAYS TERMS');
        $this->invoice($this->deal(['collection' => 'in_progress']), '700.00', '2026-12-20', '30 DAYS TERMS');
        $this->payment($overdue, '120.00', '2026-12-21', $head);

        $response = $this->dashboard($head)->assertOk();

        $this->assertSame(['unpaid', 'overdue', 'collected', 'sign_off'], array_column($response->json('kpis'), 'key'));
        $this->assertSame('1080.00', $this->kpi($response, 'unpaid')['value']);
        $this->assertSame('Across 2 invoices', $this->kpi($response, 'unpaid')['detail']);
        $this->assertSame('380.00', $this->kpi($response, 'overdue')['value']);
        $this->assertTrue($this->kpi($response, 'overdue')['alert']);
        $this->assertSame('120.00', $this->kpi($response, 'collected')['value']);
        $this->assertSame('0.00', $this->kpi($response, 'collected')['previous']);
    }

    public function test_ac336_only_an_assigned_employee_gets_stage_kpis(): void
    {
        $assigned = $this->employee('accounting', assigned: true);
        $unassigned = $this->employee('accounting', assigned: false);
        $this->deal(['accounting' => 'in_progress'], startedDaysAgo: 1);

        $response = $this->dashboard($assigned)->assertOk();
        $this->assertTrue($response->json('assigned'));
        $this->assertSame(7, $response->json('period.days'));
        $this->assertSame(['mine', 'unclaimed', 'done', 'mentions'], array_column($response->json('kpis'), 'key'));
        $this->assertSame(0, $this->kpi($response, 'mine')['value']);
        $this->assertSame(1, $this->kpi($response, 'unclaimed')['value']);
        $this->assertSame(['queue', 'done', 'mentions'], array_column($response->json('kpis'), 'key'));
        $this->assertSame(1, $this->kpi($response, 'queue')['value']);
        $this->assertCount(1, $response->json('needs_action'));

        $response = $this->dashboard($unassigned)->assertOk();
        $this->assertFalse($response->json('assigned'));
        $this->assertSame([], $response->json('kpis'));
        $this->assertSame([], $response->json('needs_action'));
    }

    public function test_ac337_comments_are_not_counted_as_work(): void
    {
        $employee = $this->employee('delivery', assigned: true);
        $scheduled = $this->deal(['delivery' => 'in_progress'], stage: 'delivery');
        $commented = $this->deal(['delivery' => 'in_progress'], stage: 'delivery');
        $this->event($scheduled, 'delivery', 'delivery.scheduled', $employee, now()->subDays(2));
        $this->event($commented, 'delivery', 'comment.added', $employee, now()->subDay());
        $this->event($commented, 'delivery', 'delivery.scheduled', $employee, now()->subDays(10));

        $done = $this->kpi($this->dashboard($employee)->assertOk(), 'done');

        $this->assertSame(1, $done['value']);
        $this->assertSame(1, $done['previous']);
    }

    public function test_ac338_sales_employee_sees_only_their_own_deals(): void
    {
        $seller = $this->employee('lead_crm', assigned: false);
        $other = $this->employee('lead_crm', assigned: false);
        $this->deal(['accounting' => 'in_progress'], owner: $seller);
        $completed = $this->deal(['collection' => 'done'], owner: $seller, status: 'completed');
        $this->stageTimes($completed, 'collection', now()->subDays(6), now()->subDays(5));
        $this->deal(['accounting' => 'in_progress'], owner: $other);

        $response = $this->dashboard($seller)->assertOk();

        $this->assertNull($response->json('assigned'));
        $this->assertSame(['active', 'completed', 'unpaid'], array_column($response->json('kpis'), 'key'));
        $this->assertSame(1, $this->kpi($response, 'active')['value']);
        $this->assertSame(1, $this->kpi($response, 'completed')['value']);
        $this->assertSame('accounting', $response->json('needs_action.0.stage'));
        $this->assertCount(1, $response->json('needs_action'));
    }

    public function test_ac339_super_admin_and_stageless_department_get_no_dashboard(): void
    {
        $admin = User::factory()->create([
            'role_id' => Role::where('role_name', 'super_admin')->value('role_id'),
            'status' => 'active',
        ]);
        $department = Department::query()->create([
            'department_name' => 'IT Department',
            'department_status' => 'active',
        ]);
        $head = User::factory()->create([
            'role_id' => Role::where('role_name', 'dept_head')->value('role_id'),
            'department_id' => $department->department_id,
            'status' => 'active',
        ]);

        foreach ([$admin, $head] as $user) {
            $response = $this->dashboard($user)->assertOk();
            $this->assertNull($response->json('stage'));
            $this->assertSame([], $response->json('kpis'));
            $this->assertSame([], $response->json('needs_action'));
        }
    }

    public function test_ac340_needs_action_lists_the_five_oldest_deals(): void
    {
        $head = $this->stageHead('accounting');
        foreach (range(1, 7) as $days) {
            $this->deal(['accounting' => 'in_progress'], startedDaysAgo: $days);
        }

        $rows = $this->dashboard($head)->assertOk()->json('needs_action');

        $this->assertCount(5, $rows);
        $this->assertSame([7, 6, 5, 4, 3], array_column($rows, 'waiting_days'));
        $this->assertSame(
            ['deal_id', 'deal_number', 'client_name', 'stage', 'stage_status', 'waiting_since', 'waiting_days', 'handler_user_id', 'handler_name'],
            ['deal_id', 'deal_number', 'client_name', 'stage', 'stage_status', 'waiting_since', 'waiting_days'],
            array_keys($rows[0]),
        );
    }

    public function test_dashboard_writes_no_history(): void
    {
        $head = $this->stageHead('accounting');
        $this->deal(['accounting' => 'in_progress'], startedDaysAgo: 1);
        $before = StageEvent::query()->count();

        $this->dashboard($head)->assertOk();

        $this->assertSame($before, StageEvent::query()->count());
    }

    private function dashboard(User $user): TestResponse
    {
        return $this->actingAs($user, 'sanctum')->getJson('/api/v1/order-tracking/dashboard');
    }

    /**
     * @return array<string, mixed>
     */
    private function kpi(TestResponse $response, string $key): array
    {
        $match = collect($response->json('kpis'))->firstWhere('key', $key);
        $this->assertNotNull($match, "KPI {$key} is missing.");

        return $match;
    }

    private function employee(string $stage, bool $assigned): User
    {
        $department = Department::query()->firstOrCreate(
            ['stage' => $stage],
            ['department_name' => ucfirst($stage).' Department', 'department_status' => 'active'],
        );
        $user = User::factory()->create([
            'role_id' => Role::where('role_name', 'employee')->value('role_id'),
            'department_id' => $department->department_id,
            'status' => 'active',
        ]);
        if ($assigned) {
            StageAssignment::create(['user_id' => $user->id, 'stage' => $stage]);
        }

        return $user;
    }

    /**
     * @param  array<string, string>  $statuses  stages not listed are not_started; lead_crm is done
     */
    private function deal(
        array $statuses,
        int $startedDaysAgo = 0,
        string $stage = 'accounting',
        string $status = 'active',
        ?User $owner = null,
    ): Deal {
        $deal = Deal::create([
            'deal_number' => 'Dashboard Deal '.uniqid(),
            'bitrix_client_ref' => 'dashboard-client-'.uniqid(),
            'client_name' => 'Dashboard Client',
            'sales_owner_user_id' => $owner?->id,
            'status' => $status,
            'imported_at' => now()->subDays(20),
        ]);

        $deal->stages()->createMany(array_map(
            fn (string $key): array => [
                'stage' => $key,
                'status' => $statuses[$key] ?? ($key === 'lead_crm' ? 'done' : 'not_started'),
                'started_at' => $key === $stage ? now()->subDays($startedDaysAgo) : null,
            ],
            self::STAGES,
        ));

        return $deal;
    }

    private function stageTimes(Deal $deal, string $stage, Carbon $startedAt, Carbon $completedAt): void
    {
        $deal->stages()->where('stage', $stage)->update([
            'started_at' => $startedAt,
            'completed_at' => $completedAt,
        ]);
    }

    private function review(Deal $deal, User $by, bool $held = false): void
    {
        DB::table('deal_reviews')->insert([
            'deal_id' => $deal->deal_id,
            'validated_by' => $by->id,
            'validated_at' => now(),
            'held_by' => $held ? $by->id : null,
            'held_at' => $held ? now() : null,
            'hold_reason' => $held ? 'Client has unpaid deals.' : null,
            'service_only' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function event(Deal $deal, string $stage, string $type, User $actor, Carbon $at): void
    {
        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => $stage,
            'event_type' => $type,
            'actor_user_id' => $actor->id,
            'payload' => [],
            'created_at' => $at,
        ]);
    }

    private function invoice(Deal $deal, string $total, string $siDate, string $term): object
    {
        $invoiceId = DB::table('sales_invoices')->insertGetId([
            'invoice_number' => 'SI-DASH-'.$deal->deal_id,
            'document_type' => 'si',
            'deal_id' => $deal->deal_id,
            'si_date' => $siDate,
            'payment_mode_id' => DB::table('payment_modes')->where('name', 'cash')->value('id'),
            'payment_term_id' => DB::table('payment_terms')->where('name', $term)->where('type', 'client')->value('id'),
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

    private function payment(object $invoice, string $amount, string $paidAt, User $by): void
    {
        DB::table('payments')->insert([
            'invoice_id' => $invoice->invoice_id,
            'deal_id' => $invoice->deal_id,
            'payment_mode_id' => DB::table('payment_modes')->where('name', 'cash')->value('id'),
            'amount' => $amount,
            'paid_at' => $paidAt,
            'recorded_by' => $by->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
