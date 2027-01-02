<?php

namespace Tests\Feature\ModuleRegistry;

use App\Models\Department;
use App\Models\Module;
use App\Models\ModuleRecord;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleRegistryTest extends TestCase
{
    use RefreshDatabase;

    protected Department $purchasing;

    protected Department $sales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);

        $this->purchasing = Department::factory()->create(['department_name' => 'Purchasing']);
        $this->sales = Department::factory()->create(['department_name' => 'Sales']);
    }

    private function actor(string $roleName, ?Department $department = null): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $roleName)->value('role_id'),
            'department_id' => $department?->department_id,
            'status' => 'active',
        ]);
    }

    public function test_super_admin_can_register_native_module_with_typed_fields_and_initial_records(): void
    {
        $admin = $this->actor('super_admin');

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/modules', [
            'name' => 'Purchase Orders',
            'address_key' => 'purchasing-po',
            'department_id' => $this->purchasing->department_id,
            'aggregate_record' => 'PO Number',
            'description' => 'Tracks purchase orders',
            'type' => 'native',
            'status' => 'active',
            'fields' => [
                ['field_name' => 'po_number', 'field_type' => 'text', 'is_required' => true],
                ['field_name' => 'quantity', 'field_type' => 'int', 'is_required' => true],
                ['field_name' => 'total_amount', 'field_type' => 'amount', 'is_required' => true],
                ['field_name' => 'order_date', 'field_type' => 'date', 'is_required' => false],
                [
                    'field_name' => 'approval_status',
                    'field_type' => 'status',
                    'is_required' => true,
                    'enum_options' => ['pending', 'approved', 'rejected'],
                ],
            ],
            'records' => [
                [
                    'aggregate_key' => 'PO-1001',
                    'payload' => [
                        'po_number' => 'PO-1001',
                        'quantity' => 5,
                        'total_amount' => 1250.50,
                        'order_date' => '2026-11-30',
                        'approval_status' => 'pending',
                    ],
                ],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Purchase Orders')
            ->assertJsonPath('data.address_key', 'purchasing-po')
            ->assertJsonPath('data.type', 'native')
            ->assertJsonPath('data.connection_status', 'n/a')
            ->assertJsonCount(5, 'data.fields');

        $this->assertDatabaseHas('modules', [
            'address_key' => 'purchasing-po',
            'department_id' => $this->purchasing->department_id,
        ]);

        $this->assertDatabaseHas('module_records', [
            'aggregate_key' => 'PO-1001',
            'source' => 'import',
        ]);
    }

    public function test_super_admin_can_register_external_module_with_connection_config(): void
    {
        $admin = $this->actor('super_admin');

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/modules', [
            'name' => 'External CRM',
            'address_key' => 'sales-crm',
            'department_id' => $this->sales->department_id,
            'aggregate_record' => 'Deal ID',
            'type' => 'external',
            'connection_status' => 'connected',
            'connection_config' => [
                'mode' => 'webhook',
                'endpoint_url' => 'https://crm.ifixz.test/webhooks/deals',
            ],
            'fields' => [
                ['field_name' => 'deal_id', 'field_type' => 'text', 'is_required' => true],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.type', 'external')
            ->assertJsonPath('data.connection_status', 'connected')
            ->assertJsonPath('data.connection_config.mode', 'webhook');
    }

    public function test_status_field_requires_enum_options_and_address_key_must_be_unique(): void
    {
        $admin = $this->actor('super_admin');
        Module::factory()->create([
            'department_id' => $this->purchasing->department_id,
            'address_key' => 'existing-key',
        ]);

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/modules', [
            'name' => 'Duplicate Key',
            'address_key' => 'existing-key',
            'department_id' => $this->purchasing->department_id,
            'aggregate_record' => 'ID',
            'type' => 'native',
            'fields' => [
                ['field_name' => 'state', 'field_type' => 'status'],
            ],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['address_key', 'fields.0.enum_options']);
    }

    public function test_duplicate_field_names_are_rejected_with_422(): void
    {
        $this->actingAs($this->actor('super_admin'), 'sanctum')
            ->postJson('/api/v1/modules', [
                'name' => 'Purchase Orders',
                'address_key' => 'purchasing-po',
                'department_id' => $this->purchasing->department_id,
                'aggregate_record' => 'PO Number',
                'type' => 'native',
                'fields' => [
                    ['field_name' => 'po_number', 'field_type' => 'text', 'is_required' => true],
                    ['field_name' => 'PO_Number', 'field_type' => 'text', 'is_required' => false],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['fields.0.field_name', 'fields.1.field_name']);

        $this->assertDatabaseCount('modules', 0);
    }

    public function test_super_admin_can_list_active_and_inactive_modules_and_filter_by_status(): void
    {
        $admin = $this->actor('super_admin');
        Module::factory()->create(['department_id' => $this->purchasing->department_id, 'status' => 'active']);
        Module::factory()->create(['department_id' => $this->sales->department_id, 'status' => 'inactive']);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/modules')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/modules?status=inactive')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'inactive');
    }

    public function test_employee_sees_only_active_modules(): void
    {
        $active = Module::factory()->create(['department_id' => $this->purchasing->department_id, 'status' => 'active']);
        Module::factory()->create(['department_id' => $this->purchasing->department_id, 'status' => 'inactive']);
        $employee = $this->actor('employee', $this->purchasing);

        $this->actingAs($employee, 'sanctum')
            ->getJson('/api/v1/modules')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.module_id', $active->module_id);

        $this->actingAs($employee, 'sanctum')
            ->getJson('/api/v1/modules?status=inactive')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_super_admin_can_update_toggle_status_and_delete_module(): void
    {
        $admin = $this->actor('super_admin');
        $module = Module::factory()->create([
            'department_id' => $this->purchasing->department_id,
            'status' => 'active',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/modules/{$module->module_id}", [
                'name' => 'Updated PO Module',
                'aggregate_record' => 'PO Number',
                'type' => 'native',
                'department_id' => $this->purchasing->department_id,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated PO Module');

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/modules/{$module->module_id}/status", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/modules/{$module->module_id}")
            ->assertOk();

        $this->assertDatabaseMissing('modules', ['module_id' => $module->module_id]);
    }

    public function test_dept_head_and_employee_only_see_own_department_modules_and_cannot_mutate_modules(): void
    {
        $purchasingModule = Module::factory()->create(['department_id' => $this->purchasing->department_id]);
        $salesModule = Module::factory()->create(['department_id' => $this->sales->department_id]);

        $head = $this->actor('dept_head', $this->purchasing);
        $employee = $this->actor('employee', $this->purchasing);

        $this->actingAs($head, 'sanctum')
            ->getJson('/api/v1/modules')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.module_id', $purchasingModule->module_id);

        $this->actingAs($employee, 'sanctum')
            ->getJson("/api/v1/modules/{$salesModule->module_id}")
            ->assertForbidden();

        $this->actingAs($head, 'sanctum')
            ->postJson('/api/v1/modules', [
                'name' => 'Unauthorized',
                'address_key' => 'unauth-mod',
                'department_id' => $this->purchasing->department_id,
                'aggregate_record' => 'ID',
                'type' => 'native',
            ])
            ->assertForbidden();
    }

    public function test_overview_dashboard_returns_role_specific_kpis_for_super_admin_dept_head_and_employee(): void
    {
        $admin = $this->actor('super_admin');
        $head = $this->actor('dept_head', $this->purchasing);
        $employee = $this->actor('employee', $this->purchasing);

        $modA = Module::factory()->create([
            'department_id' => $this->purchasing->department_id,
            'status' => 'active',
            'type' => 'external',
            'connection_status' => 'connected',
        ]);
        Module::factory()->create([
            'department_id' => $this->sales->department_id,
            'status' => 'inactive',
            'type' => 'native',
        ]);

        ModuleRecord::factory()->create([
            'module_id' => $modA->module_id,
            'department_id' => $this->purchasing->department_id,
            'assigned_to' => $employee->id,
            'status' => 'completed',
        ]);
        ModuleRecord::factory()->create([
            'module_id' => $modA->module_id,
            'department_id' => $this->purchasing->department_id,
            'assigned_to' => $employee->id,
            'status' => 'open',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/modules/overview')
            ->assertOk()
            ->assertJsonPath('data.role', 'super_admin')
            ->assertJsonPath('data.modules.total', 2)
            ->assertJsonPath('data.modules.active', 1)
            ->assertJsonPath('data.modules.inactive', 1)
            ->assertJsonPath('data.integration_hub.connected', 1);

        $this->actingAs($head, 'sanctum')
            ->getJson('/api/v1/modules/overview')
            ->assertOk()
            ->assertJsonPath('data.role', 'dept_head')
            ->assertJsonPath('data.department_modules', 1)
            ->assertJsonPath('data.kpis.total_records', 2)
            ->assertJsonPath('data.kpis.completed_records', 1);

        $this->actingAs($employee, 'sanctum')
            ->getJson('/api/v1/modules/overview')
            ->assertOk()
            ->assertJsonPath('data.role', 'employee')
            ->assertJsonPath('data.tasks.total', 2)
            ->assertJsonPath('data.tasks.open', 1)
            ->assertJsonPath('data.tasks.completed', 1)
            ->assertJsonStructure(['data' => ['bandwidth', 'performance']]);
    }

    public function test_connection_urls_are_hidden_and_survive_being_saved_back(): void
    {
        $admin = $this->actor('super_admin');
        $secretUrl = 'https://crm.example.test/rest/999/fake-token/';
        $hiddenUrl = 'https://crm.example.test/********';
        $module = Module::factory()->create([
            'department_id' => $this->sales->department_id,
            'type' => 'external',
            'connection_status' => 'connected',
            'connection_config' => ['endpoint' => $secretUrl, 'sync_interval' => '5m'],
        ]);
        $url = "/api/v1/modules/{$module->module_id}";

        foreach ([$admin, $this->actor('dept_head', $this->sales), $this->actor('employee', $this->sales)] as $user) {
            foreach (['/api/v1/modules', $url] as $path) {
                $response = $this->actingAs($user, 'sanctum')->getJson($path)->assertOk();
                $this->assertStringNotContainsString('fake-token', $response->getContent());
                $this->assertStringContainsString('crm.example.test', $response->getContent());
            }
        }

        $this->actingAs($admin, 'sanctum')
            ->putJson($url, ['connection_config' => ['endpoint' => $hiddenUrl, 'sync_interval' => '15m']])
            ->assertOk()
            ->assertJsonPath('data.connection_config.endpoint', $hiddenUrl);
        $this->assertSame(['endpoint' => $secretUrl, 'sync_interval' => '15m'], $module->fresh()->connection_config);

        $this->putJson($url, ['connection_config' => ['endpoint' => 'https://other.example.test/********']])
            ->assertUnprocessable();
        $this->assertSame($secretUrl, $module->fresh()->connection_config['endpoint']);

        $this->putJson($url, ['connection_config' => ['endpoint' => 'https://new.example.test/hook?key=new-secret']])
            ->assertOk()
            ->assertJsonPath('data.connection_config.endpoint', 'https://new.example.test/********');
        $this->assertSame('https://new.example.test/hook?key=new-secret', $module->fresh()->connection_config['endpoint']);
    }
}
