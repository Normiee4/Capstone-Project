<?php

namespace Tests\Feature\Backup;

use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Modules\Backup\Services\BackupService;
use App\Modules\OrderTracking\Services\Bitrix24PollingService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Not RefreshDatabase: its wrapping transaction would hide whether a restore commits its own.
class BackupTest extends TestCase
{
    private User $admin;

    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate:fresh');
        RefreshDatabaseState::$migrated = false; // make other test classes migrate again

        Storage::fake();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->department = Department::factory()->create(['department_name' => 'Bodega ñ ₱']);
        $this->admin = $this->user('super_admin');
        $this->actingAs($this->admin, 'sanctum');
    }

    private function user(string $role): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $role)->value('role_id'),
            'department_id' => $role === 'super_admin' ? null : $this->department->department_id,
            'status' => 'active',
        ]);
    }

    private function backup(): string
    {
        return $this->postJson('/api/v1/backups')->assertCreated()->json('data.id');
    }

    private function restore(string $id, string $confirm = 'RESTORE')
    {
        return $this->postJson("/api/v1/backups/{$id}/restore", ['confirm' => $confirm]);
    }

    public function test_restore_returns_the_database_to_the_backup(): void
    {
        $employee = $this->user('employee');
        $before = DB::table('users')->orderBy('id')->get()->toJson();
        $id = $this->backup();

        $employee->delete();
        $this->department->update(['department_name' => 'Changed']);
        $added = $this->user('employee');
        Cache::forever(Bitrix24PollingService::LAST_SUCCESSFUL_KEY, now()->toIso8601String());

        $safety = $this->restore($id)->assertOk()->json('safety_backup');

        $this->assertSame($before, DB::table('users')->orderBy('id')->get()->toJson());
        $this->assertSame('Bodega ñ ₱', $this->department->fresh()->department_name);
        $this->assertNull(Cache::get(Bitrix24PollingService::LAST_SUCCESSFUL_KEY));

        // The safety backup undoes the restore.
        $this->assertSame('pre-restore', $safety['trigger']);
        $this->restore($safety['id'])->assertOk();
        $this->assertModelExists($added);
        $this->assertModelMissing($employee);
    }

    public function test_sessions_survive_a_restore_and_are_not_in_the_file(): void
    {
        $this->admin->createToken('access-token');
        $id = $this->backup();

        $this->assertStringNotContainsString(
            '["personal_access_tokens",',
            gzdecode(Storage::get("backups/{$id}.jsonl.gz")),
        );
        $this->restore($id)->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_damaged_or_mismatched_backup_changes_nothing(): void
    {
        $id = $this->backup();
        $path = "backups/{$id}.jsonl.gz";
        $content = gzdecode(Storage::get($path));
        $this->department->update(['department_name' => 'Current']);

        $lines = explode("\n", trim($content));
        $truncated = implode("\n", array_slice($lines, 0, -2))."\n";
        $otherVersion = str_replace('create_users_table', 'create_other_table', $content);

        foreach ([gzencode($truncated), gzencode($otherVersion), 'not a backup'] as $bad) {
            Storage::put($path, $bad);
            $this->restore($id)->assertUnprocessable();
        }

        $this->assertSame('Current', $this->department->fresh()->department_name);
        $this->getJson('/api/v1/backups')->assertJsonCount(1, 'data');
    }

    public function test_restore_needs_confirmation_and_a_real_backup(): void
    {
        $id = $this->backup();

        $this->restore($id, 'yes')->assertUnprocessable();
        $this->restore('settings')->assertNotFound();
        $this->restore('..%2F..%2Fsecret')->assertNotFound();
    }

    public function test_only_super_admin_can_use_backups(): void
    {
        $id = $this->backup();

        foreach (['dept_head', 'employee'] as $role) {
            $this->actingAs($this->user($role), 'sanctum');
            $this->getJson('/api/v1/backups')->assertForbidden();
            $this->postJson('/api/v1/backups')->assertForbidden();
            $this->putJson('/api/v1/backups/settings')->assertForbidden();
            $this->restore($id)->assertForbidden();
        }
    }

    public function test_second_backup_is_refused_while_one_is_running(): void
    {
        Cache::lock('database-backup', 60)->get();

        $this->postJson('/api/v1/backups')->assertConflict();
    }

    public function test_schedule_runs_once_per_slot_and_deletes_expired_backups(): void
    {
        $service = app(BackupService::class);
        $this->travelTo('2026-12-18 00:00:00'); // 08:00 in Manila
        $this->assertFalse($service->isDue());

        $old = $this->backup();
        $this->putJson('/api/v1/backups/settings', [
            'frequency' => 'daily',
            'time' => '09:00',
            'timezone' => 'Asia/Manila',
            'retention_days' => 7,
        ])->assertOk();

        $this->assertTrue($service->isDue()); // yesterday's slot was never run
        $this->artisan('backups:run')->assertSuccessful();
        $this->assertFalse($service->isDue());

        $this->travelTo('2026-12-18 00:59:00');
        $this->assertFalse($service->isDue());
        $this->travelTo('2026-12-18 01:00:00');
        $this->assertTrue($service->isDue());

        $this->assertTrue($service->exists($old));
        $this->travelTo('2026-12-26 01:00:00');
        $this->artisan('backups:run')->assertSuccessful();
        $this->assertFalse($service->exists($old));
        $this->assertCount(1, $service->all());
    }

    public function test_weekly_schedule_waits_a_week(): void
    {
        $service = app(BackupService::class);
        $this->travelTo('2026-12-18 09:00:30');
        $service->saveSettings(['frequency' => 'weekly', 'time' => '09:00', 'timezone' => 'UTC', 'retention_days' => 30]);
        $service->runScheduled();

        $this->travelTo('2026-12-24 09:01:00');
        $this->assertFalse($service->isDue());
        $this->travelTo('2026-12-25 09:01:00');
        $this->assertTrue($service->isDue());
    }
}
