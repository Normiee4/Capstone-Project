<?php

namespace Tests\Feature\IAM;

use App\Models\Department;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealStage;
use App\Models\OrderTracking\StageAssignment;
use App\Models\Role;
use App\Models\User;
use App\Modules\OrderTracking\Services\StageAssignmentService;
use App\Support\Action;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class TrackingScopeTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptA;
    protected Department $deptB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);

        $this->deptA = Department::factory()->create();
        $this->deptB = Department::factory()->create();
    }

    private function actor(string $roleName, ?Department $department = null): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $roleName)->value('role_id'),
            'department_id' => $department?->department_id,
            'status' => 'active',
        ]);
    }

    private function deal(?User $owner = null): Deal
    {
        return Deal::create([
            'deal_number' => 'Deal #'.uniqid(),
            'bitrix_client_ref' => 'CLIENT-'.uniqid(),
            'sales_owner_user_id' => $owner?->id,
            'status' => 'active',
            'imported_at' => now(),
        ]);
    }

    public function test_au01_tracking_permission_matrix_is_seeded(): void
    {
        $permissions = [
            'super_admin' => [Action::TRACKING_VIEW, Action::TRACKING_ACT, Action::TRACKING_STAGE_APPROVE,
                Action::TRACKING_APPROVE_PROCESS, Action::TRACKING_IMPORT_RETRY, Action::TRACKING_ASSIGN],
            'dept_head' => [Action::TRACKING_VIEW, Action::TRACKING_ACT, Action::TRACKING_STAGE_APPROVE,
                Action::TRACKING_APPROVE_PROCESS, Action::TRACKING_IMPORT_RETRY, Action::TRACKING_ASSIGN],
            'employee' => [Action::TRACKING_VIEW, Action::TRACKING_ACT, Action::TRACKING_STAGE_APPROVE],
        ];

        foreach ($permissions as $roleName => $actions) {
            $role = Role::where('role_name', $roleName)->firstOrFail();
            foreach ($actions as $action) {
                $this->assertTrue($role->permissions()->where('action', $action)->exists(), "$roleName missing $action");
            }
        }

        $this->assertSame(
            'department',
            Role::where('role_name', 'dept_head')->firstOrFail()
                ->permissions()->where('action', Action::TRACKING_ASSIGN)->value('scope')
        );
    }

    public function test_au02_deal_own_scope_does_not_compare_primary_keys(): void
    {
        $employee = $this->actor('employee', $this->deptA);
        $deal = Deal::create([
            'deal_id' => $employee->id,
            'deal_number' => 'Deal #'.uniqid(),
            'bitrix_client_ref' => 'CLIENT-'.uniqid(),
            'sales_owner_user_id' => null,
            'status' => 'active',
            'imported_at' => now(),
        ]);

        $this->assertEquals($employee->id, $deal->deal_id);
        $this->assertFalse($employee->hasAction(Action::TRACKING_VIEW, $deal));
    }

    public function test_au03_sales_employee_can_view_only_owned_deals(): void
    {
        $employee = $this->actor('employee', $this->deptA);
        $owned = $this->deal($employee);
        $other = $this->deal();

        $this->assertTrue($employee->hasAction(Action::TRACKING_VIEW, $owned));
        $this->assertFalse($employee->hasAction(Action::TRACKING_VIEW, $other));
    }

    public function test_au04_unassigned_employee_cannot_act_on_deal_stage(): void
    {
        $employee = $this->actor('employee', $this->deptA);
        $deal = $this->deal();
        $stage = DealStage::create(['deal_id' => $deal->deal_id, 'stage' => 'purchasing', 'status' => 'in_progress']);

        $this->assertFalse($employee->hasAction(Action::TRACKING_ACT, $stage));
    }

    public function test_au05_assigned_employee_can_only_act_on_assigned_stage(): void
    {
        $employee = $this->actor('employee', $this->deptA);
        StageAssignment::create(['user_id' => $employee->id, 'stage' => 'purchasing']);
        $deal = $this->deal();
        $purchasing = DealStage::create(['deal_id' => $deal->deal_id, 'stage' => 'purchasing', 'status' => 'in_progress']);
        $inventory = DealStage::create(['deal_id' => $deal->deal_id, 'stage' => 'inventory', 'status' => 'not_started']);

        $this->assertTrue($employee->hasAction(Action::TRACKING_ACT, $purchasing));
        $this->assertFalse($employee->hasAction(Action::TRACKING_ACT, $inventory));
    }

    public function test_au06_stage_employee_can_view_any_deal(): void
    {
        $employee = $this->actor('employee', $this->deptA);
        StageAssignment::create(['user_id' => $employee->id, 'stage' => 'accounting']);

        $this->assertTrue($employee->hasAction(Action::TRACKING_VIEW, $this->deal()));
    }

    public function test_au07_heads_and_admins_have_tracking_access(): void
    {
        $head = $this->actor('dept_head', $this->deptA);
        $admin = $this->actor('super_admin');
        $deal = $this->deal();
        $stage = DealStage::create(['deal_id' => $deal->deal_id, 'stage' => 'accounting', 'status' => 'in_progress']);

        foreach ([$head, $admin] as $actor) {
            $this->assertTrue($actor->hasAction(Action::TRACKING_VIEW, $deal));
            $this->assertTrue($actor->hasAction(Action::TRACKING_ACT, $stage));
            $this->assertTrue($actor->hasAction(Action::TRACKING_APPROVE_PROCESS, $deal));
        }
    }

    public function test_au08_department_head_assignment_scope(): void
    {
        $head = $this->actor('dept_head', $this->deptA);
        $sameDepartment = $this->actor('employee', $this->deptA);
        $otherDepartment = $this->actor('employee', $this->deptB);
        $nonEmployee = $this->actor('dept_head', $this->deptA);

        $this->assertTrue($head->hasAction(Action::TRACKING_ASSIGN, $sameDepartment));
        $this->assertFalse($head->hasAction(Action::TRACKING_ASSIGN, $otherDepartment));
        $this->assertFalse($head->hasAction(Action::TRACKING_ASSIGN, $nonEmployee));
    }

    public function test_au09_employee_is_not_granted_process_or_import_actions(): void
    {
        $employee = $this->actor('employee', $this->deptA);

        $this->assertFalse($employee->hasAction(Action::TRACKING_ASSIGN));
        $this->assertFalse($employee->hasAction(Action::TRACKING_APPROVE_PROCESS));
        $this->assertFalse($employee->hasAction(Action::TRACKING_IMPORT_RETRY));
    }

    public function test_au10_null_target_allows_granted_tracking_action(): void
    {
        $employee = $this->actor('employee', $this->deptA);
        $admin = $this->actor('super_admin');

        $this->assertTrue($employee->hasAction(Action::TRACKING_VIEW));
        $this->assertTrue($employee->hasAction(Action::TRACKING_ACT));
        $this->assertTrue($admin->hasAction(Action::TRACKING_APPROVE_PROCESS));
    }

    public function test_au11_undefined_tracking_scope_fails_closed(): void
    {
        $employee = $this->actor('employee', $this->deptA);
        $role = $employee->role;
        $role->permissions()->updateOrCreate(
            ['action' => Action::TRACKING_ACT],
            ['scope' => 'department']
        );
        $employee->unsetRelation('role');

        $deal = $this->deal();
        $stage = DealStage::create(['deal_id' => $deal->deal_id, 'stage' => 'purchasing', 'status' => 'in_progress']);

        $this->assertFalse($employee->hasAction(Action::TRACKING_ACT, $stage));
    }

    public function test_au12_assignment_create_and_removal_are_audited(): void
    {
        Log::spy();

        $admin = $this->actor('super_admin');
        $employee = $this->actor('employee', $this->deptA);
        $service = app(StageAssignmentService::class);

        $this->actingAs($admin, 'sanctum');
        $assignment = $service->assign($admin, $employee, 'purchasing');
        $service->remove($admin, $assignment);

        Log::shouldHaveReceived('info')->withArgs(function (string $message, array $context) {
            return str_starts_with($message, 'audit: tracking.assignment.updated');
        });
    }
}
