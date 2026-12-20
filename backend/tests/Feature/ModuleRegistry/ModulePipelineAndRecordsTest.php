<?php

namespace Tests\Feature\ModuleRegistry;

use App\Models\Department;
use App\Models\Module;
use App\Models\ModuleField;
use App\Models\ModuleRecord;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ModulePipelineAndRecordsTest extends TestCase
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

    private function createPurchasingModule(): Module
    {
        $module = Module::factory()->create([
            'department_id' => $this->purchasing->department_id,
            'aggregate_record' => 'PO Number',
        ]);

        ModuleField::factory()->create([
            'module_id' => $module->module_id,
            'field_name' => 'po_number',
            'field_type' => 'text',
            'is_required' => true,
        ]);
        ModuleField::factory()->create([
            'module_id' => $module->module_id,
            'field_name' => 'amount',
            'field_type' => 'amount',
            'is_required' => true,
        ]);
        ModuleField::factory()->create([
            'module_id' => $module->module_id,
            'field_name' => 'status',
            'field_type' => 'status',
            'is_required' => true,
            'enum_options' => ['draft', 'approved'],
        ]);

        return $module;
    }

    public function test_super_admin_can_define_pipeline_rules_and_validate_payloads(): void
    {
        $admin = $this->actor('super_admin');
        $module = $this->createPurchasingModule();

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/modules/{$module->module_id}/pipeline-rules", [
                'rules' => [
                    [
                        'field_name' => 'amount',
                        'rule_type' => 'min',
                        'rule_value' => '100',
                        'error_message' => 'PO amount must be at least 100.',
                    ],
                    [
                        'field_name' => 'po_number',
                        'rule_type' => 'regex',
                        'rule_value' => '/^PO-\d+$/',
                        'error_message' => 'PO number must match PO-123 format.',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonCount(2, 'data.pipeline_rules');

        $validationResponse = $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/modules/{$module->module_id}/pipeline/validate", [
                'records' => [
                    [
                        'po_number' => 'PO-200',
                        'amount' => 250.00,
                        'status' => 'approved',
                    ],
                    [
                        'po_number' => 'BAD-1',
                        'amount' => 50,
                        'status' => 'invalid_state',
                    ],
                ],
            ]);

        $validationResponse->assertOk()
            ->assertJsonPath('data.valid_count', 1)
            ->assertJsonPath('data.invalid_count', 1);
    }

    public function test_super_admin_can_import_csv_file_into_module_records(): void
    {
        Storage::fake();
        $admin = $this->actor('super_admin');
        $module = $this->createPurchasingModule();

        $csvContent = "po_number,amount,status\nPO-101,500.25,draft\nPO-102,900.00,approved\n";
        $file = UploadedFile::fake()->createWithContent('po_import.csv', $csvContent);

        $this->actingAs($admin, 'sanctum')
            ->post("/api/v1/modules/{$module->module_id}/import", [
                'import_file' => $file,
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.imported_count', 2);

        $this->assertDatabaseCount('module_records', 2);
        $this->assertDatabaseHas('module_records', [
            'module_id' => $module->module_id,
            'aggregate_key' => 'PO-101',
            'source' => 'import',
        ]);

        $files = Storage::files("imports/{$module->module_id}");
        $this->assertCount(1, $files);
        $this->assertStringEndsWith('_po-import.csv', $files[0]);
        $this->assertSame($csvContent, Storage::get($files[0]));
    }

    public function test_import_rejects_invalid_rows_with_structured_errors(): void
    {
        $admin = $this->actor('super_admin');
        $module = $this->createPurchasingModule();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/modules/{$module->module_id}/import", [
                'records' => [
                    ['po_number' => 'PO-300', 'amount' => 'not-a-number', 'status' => 'draft'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['errors']);

        $this->assertDatabaseCount('module_records', 0);
    }

    public function test_module_records_respect_super_admin_dept_head_and_employee_scopes(): void
    {
        $module = $this->createPurchasingModule();
        $employeeA = $this->actor('employee', $this->purchasing);
        $employeeB = $this->actor('employee', $this->purchasing);
        $head = $this->actor('dept_head', $this->purchasing);
        $salesHead = $this->actor('dept_head', $this->sales);

        ModuleRecord::factory()->create([
            'module_id' => $module->module_id,
            'department_id' => $this->purchasing->department_id,
            'assigned_to' => $employeeA->id,
        ]);
        ModuleRecord::factory()->create([
            'module_id' => $module->module_id,
            'department_id' => $this->purchasing->department_id,
            'assigned_to' => $employeeB->id,
        ]);

        // Employee sees only own assigned records
        $this->actingAs($employeeA, 'sanctum')
            ->getJson("/api/v1/modules/{$module->module_id}/records")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Dept head of same department sees all department module records
        $this->actingAs($head, 'sanctum')
            ->getJson("/api/v1/modules/{$module->module_id}/records")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // Dept head of another department is forbidden
        $this->actingAs($salesHead, 'sanctum')
            ->getJson("/api/v1/modules/{$module->module_id}/records")
            ->assertForbidden();
    }

    public function test_employee_can_create_and_update_own_record_validated_against_schema(): void
    {
        $module = $this->createPurchasingModule();
        $employee = $this->actor('employee', $this->purchasing);
        $teammate = $this->actor('employee', $this->purchasing);

        $createResponse = $this->actingAs($employee, 'sanctum')
            ->postJson("/api/v1/modules/{$module->module_id}/records", [
                'aggregate_key' => 'PO-555',
                'payload' => [
                    'po_number' => 'PO-555',
                    'amount' => 320.00,
                    'status' => 'draft',
                ],
            ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.aggregate_key', 'PO-555')
            ->assertJsonPath('data.assigned_to', $employee->id);

        $recordId = $createResponse->json('data.record_id');

        $this->actingAs($teammate, 'sanctum')
            ->putJson("/api/v1/modules/{$module->module_id}/records/{$recordId}", [
                'status' => 'completed',
            ])
            ->assertForbidden();

        $this->actingAs($employee, 'sanctum')
            ->putJson("/api/v1/modules/{$module->module_id}/records/{$recordId}", [
                'status' => 'completed',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
    }

    public function test_record_archive_enforces_role_scopes(): void
    {
        $module = $this->createPurchasingModule();
        $head = $this->actor('dept_head', $this->purchasing);
        $salesHead = $this->actor('dept_head', $this->sales);
        $employee = $this->actor('employee', $this->purchasing);
        $teammate = $this->actor('employee', $this->purchasing);

        $ownRecord = ModuleRecord::factory()->create([
            'module_id' => $module->module_id,
            'department_id' => $this->purchasing->department_id,
            'assigned_to' => $employee->id,
        ]);
        $teammateRecord = ModuleRecord::factory()->create([
            'module_id' => $module->module_id,
            'department_id' => $this->purchasing->department_id,
            'assigned_to' => $teammate->id,
        ]);

        // Employee cannot archive a teammate's record (own scope)
        $this->actingAs($employee, 'sanctum')
            ->patchJson("/api/v1/modules/{$module->module_id}/records/{$teammateRecord->record_id}/archive")
            ->assertForbidden();

        // Dept head of another department cannot archive (department scope)
        $this->actingAs($salesHead, 'sanctum')
            ->patchJson("/api/v1/modules/{$module->module_id}/records/{$ownRecord->record_id}/archive")
            ->assertForbidden();

        // Dept head of the owning department can archive
        $this->actingAs($head, 'sanctum')
            ->patchJson("/api/v1/modules/{$module->module_id}/records/{$teammateRecord->record_id}/archive")
            ->assertOk()
            ->assertJsonPath('data.status', 'archived');

        // Employee can archive their own assigned record
        $this->actingAs($employee, 'sanctum')
            ->patchJson("/api/v1/modules/{$module->module_id}/records/{$ownRecord->record_id}/archive")
            ->assertOk()
            ->assertJsonPath('data.status', 'archived');

        $this->assertDatabaseHas('module_records', [
            'record_id' => $ownRecord->record_id,
            'status' => 'archived',
        ]);
        $this->assertDatabaseHas('module_records', [
            'record_id' => $teammateRecord->record_id,
            'status' => 'archived',
        ]);
    }

    public function test_archive_rejects_record_belonging_to_another_module(): void
    {
        $moduleA = $this->createPurchasingModule();
        $moduleB = Module::factory()->create([
            'department_id' => $this->purchasing->department_id,
            'aggregate_record' => 'PO Number',
        ]);
        $admin = $this->actor('super_admin');

        $record = ModuleRecord::factory()->create([
            'module_id' => $moduleB->module_id,
            'department_id' => $this->purchasing->department_id,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/modules/{$moduleA->module_id}/records/{$record->record_id}/archive")
            ->assertNotFound();

        $this->assertDatabaseHas('module_records', [
            'record_id' => $record->record_id,
            'status' => 'open',
        ]);
    }
}
