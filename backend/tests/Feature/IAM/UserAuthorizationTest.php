<?php

namespace Tests\Feature\IAM;

use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Support\Action;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserAuthorizationTest extends TestCase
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

    private function employee(Department $department): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', 'employee')->value('role_id'),
            'department_id' => $department->department_id,
            'status' => 'active',
        ]);
    }

    public function test_action_matrix_is_seeded(): void
    {
        $this->assertTrue($this->actor('super_admin')->hasAction(Action::USERS_CREATE));
        $this->assertTrue($this->actor('dept_head', $this->deptA)->hasAction(Action::USERS_INVITE));
        $this->assertFalse($this->actor('dept_head', $this->deptA)->hasAction(Action::USERS_DELETE));
        $this->assertTrue($this->actor('employee', $this->deptA)->hasAction(Action::RECORDS_APPROVE));
        $this->assertFalse($this->actor('employee', $this->deptA)->hasAction(Action::USERS_VIEW));
    }

    public function test_employee_own_scope_only_matches_the_actor(): void
    {
        $employee = $this->employee($this->deptA);
        $teammate = $this->employee($this->deptA);

        $this->assertTrue($employee->hasAction(Action::RECORDS_UPDATE, $employee));
        $this->assertFalse($employee->hasAction(Action::RECORDS_UPDATE, $teammate));
    }

    public function test_super_admin_can_list_all_users(): void
    {
        $this->employee($this->deptA);
        $this->employee($this->deptB);

        $this->actingAs($this->actor('super_admin'), 'sanctum')
            ->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonCount(3, 'data'); // actor + 2 employees
    }

    public function test_department_head_only_lists_employees_in_own_department(): void
    {
        $head = $this->actor('dept_head', $this->deptA);
        $this->employee($this->deptA);
        $this->employee($this->deptB);

        $response = $this->actingAs($head, 'sanctum')->getJson('/api/v1/users');

        $response->assertOk()->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.department', $this->deptA->department_name);
    }

    public function test_employee_cannot_list_users(): void
    {
        $this->actingAs($this->actor('employee', $this->deptA), 'sanctum')
            ->getJson('/api/v1/users')
            ->assertForbidden();
    }

    public function test_department_head_can_update_employee_in_own_department_without_password(): void
    {
        $head = $this->actor('dept_head', $this->deptA);
        $employee = $this->employee($this->deptA);

        $this->actingAs($head, 'sanctum')
            ->putJson("/api/v1/users/{$employee->id}", [
                'name' => 'Renamed Employee',
                'email' => $employee->email,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed Employee');
    }

    public function test_department_head_cannot_update_employee_in_another_department(): void
    {
        $head = $this->actor('dept_head', $this->deptA);
        $outsider = $this->employee($this->deptB);

        $this->actingAs($head, 'sanctum')
            ->putJson("/api/v1/users/{$outsider->id}", [
                'name' => 'Hijacked',
                'email' => $outsider->email,
            ])
            ->assertForbidden();
    }

    public function test_department_head_cannot_escalate_role(): void
    {
        $head = $this->actor('dept_head', $this->deptA);
        $employee = $this->employee($this->deptA);

        $this->actingAs($head, 'sanctum')
            ->putJson("/api/v1/users/{$employee->id}", [
                'name' => $employee->name,
                'email' => $employee->email,
                'role_id' => Role::where('role_name', 'dept_head')->value('role_id'),
            ])
            ->assertForbidden();
    }

    public function test_update_rejects_duplicate_email(): void
    {
        $head = $this->actor('dept_head', $this->deptA);
        $employee = $this->employee($this->deptA);
        $other = $this->employee($this->deptA);

        $this->actingAs($head, 'sanctum')
            ->putJson("/api/v1/users/{$employee->id}", [
                'name' => $employee->name,
                'email' => $other->email,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_super_admin_cannot_delete_self(): void
    {
        $admin = $this->actor('super_admin');

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/users/{$admin->id}")
            ->assertForbidden();
    }

    public function test_last_active_super_admin_cannot_be_demoted_or_suspended(): void
    {
        $admin = $this->actor('super_admin');
        $other = $this->actor('super_admin');
        $other->update(['status' => 'suspended']);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/users/{$admin->id}", [
                'name' => $admin->name,
                'email' => $admin->email,
                'role_id' => Role::where('role_name', 'employee')->value('role_id'),
                'department_id' => $this->deptA->department_id,
            ])
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/users/{$admin->id}", [
                'name' => $admin->name,
                'email' => $admin->email,
                'status' => 'suspended',
            ])
            ->assertForbidden();

        $this->assertSame('active', $admin->fresh()->status);
        $this->assertSame('super_admin', $admin->fresh()->role->role_name);
    }

    public function test_a_super_admin_can_be_suspended_while_another_stays_active(): void
    {
        $admin = $this->actor('super_admin');
        $other = $this->actor('super_admin');

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/users/{$other->id}", [
                'name' => $other->name,
                'email' => $other->email,
                'status' => 'suspended',
            ])
            ->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/users/{$other->id}")
            ->assertOk();
    }

    public function test_super_admin_can_create_a_user_with_a_hashed_password(): void
    {
        $admin = $this->actor('super_admin');

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/users', [
            'name' => 'New Hire',
            'email' => 'hire@example.com',
            'password' => 'secret-password',
            'role_id' => Role::where('role_name', 'employee')->value('role_id'),
            'department_id' => $this->deptA->department_id,
            'status' => 'active',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.email', 'hire@example.com')
            ->assertJsonMissingPath('data.password');

        $stored = User::where('email', 'hire@example.com')->firstOrFail();
        $this->assertNotSame('secret-password', $stored->password);
        $this->assertTrue(Hash::check('secret-password', $stored->password));
        $this->assertSame('active', $stored->status);
    }

    public function test_create_user_rejects_duplicate_email(): void
    {
        $admin = $this->actor('super_admin');
        $existing = $this->employee($this->deptA);

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/users', [
            'name' => 'Duplicate',
            'email' => $existing->email,
            'password' => 'secret-password',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('users', 2);
    }

    public function test_employee_cannot_create_users(): void
    {
        $this->actingAs($this->actor('employee', $this->deptA), 'sanctum')
            ->postJson('/api/v1/users', [
                'name' => 'Sneaky',
                'email' => 'sneaky@example.com',
                'password' => 'secret-password',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'sneaky@example.com']);
    }

    public function test_department_head_cannot_create_users_until_invite_flow_lands(): void
    {
        // dept_head holds users.invite, not users.create; the can:users.create
        // route gate rejects them before guardProvisioning's dept-head branch
        // runs (IAM-06 invite flow pending — see MEMORY.md).
        $head = $this->actor('dept_head', $this->deptA);

        $this->actingAs($head, 'sanctum')->postJson('/api/v1/users', [
            'name' => 'Invitee',
            'email' => 'invitee@example.com',
            'password' => 'secret-password',
            'role_id' => Role::where('role_name', 'employee')->value('role_id'),
            'department_id' => $this->deptA->department_id,
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'invitee@example.com']);
    }

    public function test_super_admin_can_view_any_user(): void
    {
        $admin = $this->actor('super_admin');
        $employee = $this->employee($this->deptB);

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/users/{$employee->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $employee->id)
            ->assertJsonPath('data.email', $employee->email)
            ->assertJsonMissingPath('data.password');
    }

    public function test_department_head_can_only_view_users_in_own_department(): void
    {
        $head = $this->actor('dept_head', $this->deptA);
        $insider = $this->employee($this->deptA);
        $outsider = $this->employee($this->deptB);

        $this->actingAs($head, 'sanctum')
            ->getJson("/api/v1/users/{$insider->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $insider->id);

        $this->actingAs($head, 'sanctum')
            ->getJson("/api/v1/users/{$outsider->id}")
            ->assertForbidden();
    }

    public function test_employee_cannot_view_any_user_record(): void
    {
        $viewer = $this->actor('employee', $this->deptA);
        $target = $this->employee($this->deptA);

        $this->actingAs($viewer, 'sanctum')
            ->getJson("/api/v1/users/{$target->id}")
            ->assertForbidden();
    }
}
