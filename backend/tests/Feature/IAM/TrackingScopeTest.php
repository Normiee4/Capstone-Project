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
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpException;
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

    public function test_au17_an_employee_acts_on_a_deal_stage_only_while_handling_it(): void
    {
        $this->deptA->update(['stage' => 'delivery']);
        $employee = $this->actor('employee', $this->deptA);
        $other = $this->actor('employee', $this->deptA);
        StageAssignment::create(['user_id' => $employee->id, 'stage' => 'delivery']);
        StageAssignment::create(['user_id' => $other->id, 'stage' => 'delivery']);
        $deal = $this->deal();
        $stage = DealStage::create(['deal_id' => $deal->deal_id, 'stage' => 'delivery', 'status' => 'in_progress']);

        $this->assertFalse($employee->hasAction(Action::TRACKING_ACT, $stage));
        $stage->update(['handler_user_id' => $other->id]);
        $this->assertFalse($employee->hasAction(Action::TRACKING_ACT, $stage));
        $stage->update(['handler_user_id' => $employee->id]);
        $this->assertTrue($employee->hasAction(Action::TRACKING_ACT, $stage));
    }

    public function test_au18_unsaved_stages_and_heads_ignore_the_handler(): void
    {
        $this->deptA->update(['stage' => 'delivery']);
        $employee = $this->actor('employee', $this->deptA);
        $other = $this->actor('employee', $this->deptA);
        $head = $this->actor('dept_head', $this->deptA);
        StageAssignment::create(['user_id' => $employee->id, 'stage' => 'delivery']);
        $deal = $this->deal();
        $stage = DealStage::create(['deal_id' => $deal->deal_id, 'stage' => 'delivery', 'status' => 'in_progress', 'handler_user_id' => $other->id]);

        $this->assertTrue($employee->hasAction(Action::TRACKING_ACT, new DealStage(['stage' => 'delivery'])));
        $this->assertTrue($head->hasAction(Action::TRACKING_ACT, $stage));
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
        // v1.3 / v7.2 matrix: action => scope, and nothing else for tracking.*.
        $expected = [
            'super_admin' => [
                Action::TRACKING_VIEW => 'all',
                Action::TRACKING_IMPORT_RETRY => 'all',
                Action::TRACKING_ASSIGN => 'all',
            ],
            'dept_head' => [
                Action::TRACKING_VIEW => 'all',
                Action::TRACKING_ACT => 'department',
                Action::TRACKING_STAGE_APPROVE => 'department',
                Action::TRACKING_STAGE_MOVE => 'department',
                Action::TRACKING_APPROVE_PROCESS => 'all',
                Action::TRACKING_IMPORT_RETRY => 'all',
                Action::TRACKING_ASSIGN => 'department',
            ],
            'employee' => [
                Action::TRACKING_VIEW => 'own',
                Action::TRACKING_ACT => 'own',
            ],
        ];

        foreach ($expected as $roleName => $actions) {
            $granted = Role::where('role_name', $roleName)->firstOrFail()
                ->permissions()->where('action', 'like', 'tracking.%')->pluck('scope', 'action')->all();
            ksort($granted);
            ksort($actions);
            $this->assertSame($actions, $granted, $roleName);
        }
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
        // Since v1.4 the employee must also handle the deal's stage.
        $purchasing = DealStage::create(['deal_id' => $deal->deal_id, 'stage' => 'purchasing', 'status' => 'in_progress', 'handler_user_id' => $employee->id]);
        $inventory = DealStage::create(['deal_id' => $deal->deal_id, 'stage' => 'inventory', 'status' => 'not_started', 'handler_user_id' => $employee->id]);

        $this->assertTrue($employee->hasAction(Action::TRACKING_ACT, $purchasing));
        $this->assertFalse($employee->hasAction(Action::TRACKING_ACT, $inventory));
    }

    public function test_au06_stage_employee_can_view_any_deal(): void
    {
        $employee = $this->actor('employee', $this->deptA);
        StageAssignment::create(['user_id' => $employee->id, 'stage' => 'accounting']);

        $this->assertTrue($employee->hasAction(Action::TRACKING_VIEW, $this->deal()));
    }

    public function test_au07_heads_and_admins_view_every_deal_and_only_heads_approve_processes(): void
    {
        $head = $this->actor('dept_head', $this->deptA);
        $admin = $this->actor('super_admin');
        $deal = $this->deal();

        $this->assertTrue($head->hasAction(Action::TRACKING_VIEW, $deal));
        $this->assertTrue($admin->hasAction(Action::TRACKING_VIEW, $deal));
        $this->assertTrue($head->hasAction(Action::TRACKING_APPROVE_PROCESS, $deal));
        $this->assertFalse($admin->hasAction(Action::TRACKING_APPROVE_PROCESS, $deal));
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
        $head = $this->actor('dept_head', $this->deptA);

        $this->assertTrue($employee->hasAction(Action::TRACKING_VIEW));
        $this->assertTrue($employee->hasAction(Action::TRACKING_ACT));
        $this->assertTrue($head->hasAction(Action::TRACKING_APPROVE_PROCESS));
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

        $this->deptA->update(['stage' => 'purchasing']);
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

    public function test_technical_assignment_is_saved_and_employee_can_only_act_on_assigned_stages(): void
    {
        $this->deptA->update(['stage' => 'technical']);
        $admin = $this->actor('super_admin');
        $employee = $this->actor('employee', $this->deptA);
        $assignment = app(StageAssignmentService::class)->assign($admin, $employee, 'technical');

        $this->assertDatabaseHas('stage_assignments', [
            'id' => $assignment->id,
            'user_id' => $employee->id,
            'stage' => 'technical',
        ]);

        $deal = $this->deal();
        $technical = DealStage::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'technical',
            'status' => 'in_progress',
            'handler_user_id' => $employee->id,
        ]);
        $inventory = DealStage::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'inventory',
            'status' => 'not_started',
        ]);

        $this->assertTrue($employee->hasAction(Action::TRACKING_ACT, $technical));
        $this->assertFalse($employee->hasAction(Action::TRACKING_ACT, $inventory));
    }

    public function test_employee_without_technical_assignment_cannot_act_on_technical_stage(): void
    {
        $employee = $this->actor('employee', $this->deptA);
        $deal = $this->deal();
        $technical = DealStage::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'technical',
            'status' => 'in_progress',
        ]);

        $this->assertFalse($employee->hasAction(Action::TRACKING_ACT, $technical));
    }

    public function test_an_employee_is_assigned_only_their_department_stage(): void
    {
        $this->deptA->update(['stage' => 'inventory']);
        $employee = $this->actor('employee', $this->deptA);

        try {
            app(StageAssignmentService::class)->assign($this->actor('super_admin'), $employee, 'purchasing');
            $this->fail('Assigning another department stage must be refused.');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertDatabaseMissing('stage_assignments', ['user_id' => $employee->id]);
    }

    public function test_invalid_stage_assignment_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $admin = $this->actor('super_admin');
        $employee = $this->actor('employee', $this->deptA);

        app(StageAssignmentService::class)->assign($admin, $employee, 'not_a_stage');
    }

    public function test_duplicate_technical_assignments_are_rejected(): void
    {
        $employee = $this->actor('employee', $this->deptA);
        $uniqueIndexes = array_column(
            array_filter(Schema::getIndexes('stage_assignments'), fn (array $index) => $index['unique']),
            'columns'
        );

        $this->assertContains(['user_id', 'stage'], $uniqueIndexes);
        StageAssignment::create(['user_id' => $employee->id, 'stage' => 'technical']);

        $this->expectException(QueryException::class);
        StageAssignment::create(['user_id' => $employee->id, 'stage' => 'technical']);
    }

    public function test_duplicate_technical_deal_stages_are_rejected(): void
    {
        $deal = $this->deal();
        $uniqueIndexes = array_column(
            array_filter(Schema::getIndexes('deal_stages'), fn (array $index) => $index['unique']),
            'columns'
        );

        $this->assertContains(['deal_id', 'stage'], $uniqueIndexes);

        $stage = DealStage::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'technical',
        ]);
        $this->assertSame('not_started', $stage->fresh()->status);

        $this->expectException(QueryException::class);
        DealStage::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'technical',
            'status' => 'not_started',
        ]);
    }

    public function test_technical_stage_migration_refuses_rollback_while_rows_exist(): void
    {
        $employee = $this->actor('employee', $this->deptA);
        $assignment = StageAssignment::create(['user_id' => $employee->id, 'stage' => 'technical']);
        $deal = $this->deal();
        $stage = DealStage::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'technical',
            'status' => 'in_progress',
        ]);
        $migration = require database_path('migrations/2026_12_04_000001_add_technical_tracking_stage.php');
        $rollbackRefused = false;

        try {
            $migration->down();
        } catch (\RuntimeException $exception) {
            $rollbackRefused = true;
            $this->assertSame(
                'Cannot remove technical tracking stage while technical rows exist.',
                $exception->getMessage()
            );
        }

        $this->assertTrue($rollbackRefused);
        $this->assertDatabaseHas('stage_assignments', [
            'id' => $assignment->id,
            'user_id' => $employee->id,
            'stage' => 'technical',
        ]);
        $this->assertDatabaseHas('deal_stages', [
            'deal_stage_id' => $stage->deal_stage_id,
            'deal_id' => $deal->deal_id,
            'stage' => 'technical',
        ]);
    }

    public function test_stage_enum_migration_preserves_existing_rows(): void
    {
        $employee = $this->actor('employee', $this->deptA);
        $assignment = StageAssignment::create(['user_id' => $employee->id, 'stage' => 'inventory']);
        $deal = $this->deal();
        $stage = DealStage::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'inventory',
            'status' => 'partial',
        ]);
        $migration = require database_path('migrations/2026_12_04_000001_add_technical_tracking_stage.php');

        $migration->down();
        $migration->up();

        $this->assertDatabaseHas('stage_assignments', [
            'id' => $assignment->id,
            'user_id' => $employee->id,
            'stage' => 'inventory',
        ]);
        $this->assertDatabaseHas('deal_stages', [
            'deal_stage_id' => $stage->deal_stage_id,
            'deal_id' => $deal->deal_id,
            'stage' => 'inventory',
            'status' => 'partial',
        ]);
    }
}
