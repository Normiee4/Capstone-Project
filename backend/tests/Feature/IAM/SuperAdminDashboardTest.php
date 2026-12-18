<?php

namespace Tests\Feature\IAM;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\OrderTracking\Deal;
use App\Models\Role;
use App\Models\User;
use App\Notifications\UserInvited;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SuperAdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        Notification::fake();

        $this->department = Department::factory()->create();
        $this->admin = $this->user('super_admin');
    }

    private function roleId(string $name): int
    {
        return (int) Role::where('role_name', $name)->value('role_id');
    }

    private function user(string $role, ?Department $department = null, string $status = 'active'): User
    {
        return User::factory()->create([
            'role_id' => $this->roleId($role),
            'department_id' => $department?->department_id,
            'status' => $status,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'New Employee',
            'email' => 'new@example.com',
            'role_id' => $this->roleId('employee'),
            'department_id' => $this->department->department_id,
        ], $overrides);
    }

    private function invite(array $overrides = []): array
    {
        $url = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/users/invitations', $this->payload($overrides))
            ->assertCreated()
            ->json('invite_url');

        return $this->credentials($url);
    }

    private function credentials(string $url): array
    {
        $this->assertStringStartsWith(config('app.frontend_url').'/accept-invite?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        return $query + ['password' => 'my-password-1', 'password_confirmation' => 'my-password-1'];
    }

    public function test_invited_employee_can_accept_once_and_sign_in(): void
    {
        $credentials = $this->invite();
        $user = User::where('email', 'new@example.com')->firstOrFail();

        $this->assertSame('invited', $user->status);
        $this->assertSame($this->roleId('employee'), $user->role_id);
        Notification::assertSentTo($user, UserInvited::class);

        $this->postJson('/api/v1/auth/accept-invitation', $credentials)->assertOk();

        $user->refresh();
        $this->assertSame('active', $user->status);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('my-password-1', $user->password));

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'my-password-1'])->assertOk();
        $this->postJson('/api/v1/auth/accept-invitation', $credentials)->assertUnprocessable();
    }

    public function test_role_and_department_are_required_before_inviting(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        $this->postJson('/api/v1/users/invitations', $this->payload(['role_id' => null]))
            ->assertJsonValidationErrors('role_id');
        $this->postJson('/api/v1/users/invitations', $this->payload(['department_id' => null]))
            ->assertJsonValidationErrors('department_id');
        $this->postJson('/api/v1/users/invitations', $this->payload([
            'role_id' => $this->roleId('super_admin'),
            'department_id' => null,
        ]))->assertCreated();
    }

    public function test_invitation_expires_after_72_hours(): void
    {
        $credentials = $this->invite();

        $this->travel(73)->hours();

        $this->postJson('/api/v1/auth/accept-invitation', $credentials)->assertUnprocessable();
        $this->assertSame('invited', User::where('email', 'new@example.com')->value('status'));
    }

    public function test_resending_replaces_the_old_link(): void
    {
        $old = $this->invite();
        $user = User::where('email', 'new@example.com')->firstOrFail();

        $new = $this->credentials(
            $this->postJson("/api/v1/users/{$user->id}/invitation")->assertOk()->json('invite_url'),
        );

        $this->postJson('/api/v1/auth/accept-invitation', $old)->assertUnprocessable();
        $this->postJson('/api/v1/auth/accept-invitation', $new)->assertOk();
        $this->postJson("/api/v1/users/{$user->id}/invitation")->assertUnprocessable();
    }

    public function test_suspending_an_invited_user_disables_the_link(): void
    {
        $credentials = $this->invite();
        User::where('email', 'new@example.com')->update(['status' => 'suspended']);

        $this->postJson('/api/v1/auth/accept-invitation', $credentials)->assertUnprocessable();
    }

    public function test_department_head_cannot_invite_or_reissue_beyond_own_employees(): void
    {
        $head = $this->user('dept_head', $this->department);
        $pendingHead = $this->user('dept_head', $this->department, 'invited');
        $this->actingAs($head, 'sanctum');

        $this->postJson('/api/v1/users/invitations', $this->payload())->assertCreated();
        $this->postJson('/api/v1/users/invitations', $this->payload([
            'email' => 'other@example.com',
            'role_id' => $this->roleId('dept_head'),
        ]))->assertForbidden();
        $this->postJson("/api/v1/users/{$pendingHead->id}/invitation")->assertForbidden();
    }

    public function test_users_can_be_searched_and_filtered(): void
    {
        $this->invite();

        $this->getJson('/api/v1/users?q=new@&status=invited')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.role_id', $this->roleId('employee'));
        $this->getJson('/api/v1/users?q=new@&status=active')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_audit_log_records_user_actions_without_secrets(): void
    {
        $credentials = $this->invite();
        $user = User::where('email', 'new@example.com')->firstOrFail();

        $this->putJson("/api/v1/users/{$user->id}", [
            'name' => 'Changed',
            'email' => $user->email,
            'password' => 'another-secret-1',
        ])->assertOk();
        $this->deleteJson("/api/v1/users/{$user->id}")->assertOk();

        $this->getJson('/api/v1/audit-logs?q=new@example.com')
            ->assertOk()
            ->assertJsonPath('data.0.event', 'user.deleted')
            ->assertJsonPath('data.0.actor_label', $this->admin->email)
            ->assertJsonPath('data.1.metadata.changes.name', 'Changed')
            ->assertJsonPath('data.1.metadata.password_changed', true)
            ->assertJsonPath('data.2.event', 'user.invited');

        $stored = AuditLog::all()->toJson();
        $this->assertStringNotContainsString($credentials['token'], $stored);
        $this->assertStringNotContainsString('another-secret-1', $stored);
        $this->assertStringNotContainsString('$2y$', $stored);
    }

    public function test_activity_shows_stage_counts_and_events(): void
    {
        $deal = Deal::create([
            'bitrix_deal_id' => 'bitrix-1',
            'deal_number' => 'D-001',
            'bitrix_client_ref' => 'client-1',
            'status' => 'active',
            'imported_at' => now(),
        ]);
        $deal->stages()->create(['stage' => 'accounting', 'status' => 'in_progress']);
        $deal->stageEvents()->create([
            'stage' => 'accounting',
            'event_type' => 'review.validated',
            'actor_user_id' => $this->admin->id,
            'created_at' => now(),
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/monitoring/activity')
            ->assertOk()
            ->assertJsonPath('stages.accounting.in_progress', 1)
            ->assertJsonPath('data.0.deal_number', $deal->deal_number)
            ->assertJsonPath('data.0.actor', $this->admin->name);
    }

    public function test_departments_list_is_scoped(): void
    {
        $head = $this->user('dept_head', $this->department);
        Department::factory()->create();

        $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/departments')
            ->assertOk()
            ->assertJsonCount(2, 'data');
        $this->actingAs($head, 'sanctum')->getJson('/api/v1/departments')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.heads.0', $head->name);
    }

    public function test_employee_cannot_reach_admin_endpoints(): void
    {
        $this->actingAs($this->user('employee', $this->department), 'sanctum');

        foreach (['users', 'roles', 'departments', 'audit-logs'] as $path) {
            $this->getJson("/api/v1/{$path}")->assertForbidden();
        }
        $this->postJson('/api/v1/users/invitations', $this->payload())->assertForbidden();
    }
}
