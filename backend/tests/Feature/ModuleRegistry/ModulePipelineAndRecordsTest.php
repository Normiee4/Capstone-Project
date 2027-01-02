<?php

namespace Tests\Feature\ModuleRegistry;

use App\Models\Department;
use App\Models\Module;
use App\Models\ModuleField;
use App\Models\ModuleRecord;
use App\Models\Role;
use App\Models\User;
use App\Modules\ModuleRegistry\Services\RecordCleaningService;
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

    public function test_employee_can_import_only_into_own_department_module(): void
    {
        $module = $this->createPurchasingModule();
        $rows = ['records' => [['po_number' => 'PO-400', 'amount' => 50, 'status' => 'draft']]];

        $this->actingAs($this->actor('employee', $this->purchasing), 'sanctum')
            ->postJson("/api/v1/modules/{$module->module_id}/import", $rows)
            ->assertCreated()
            ->assertJsonPath('data.imported_count', 1);

        $this->actingAs($this->actor('employee', $this->sales), 'sanctum')
            ->postJson("/api/v1/modules/{$module->module_id}/import", $rows)
            ->assertForbidden();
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

    public function test_dirty_csv_is_cleaned_in_the_preview_then_good_rows_are_imported(): void
    {
        Storage::fake();
        $admin = $this->actor('super_admin');
        $module = $this->createPurchasingModule();
        foreach (['quantity' => 'int', 'ordered_on' => 'date'] as $name => $type) {
            ModuleField::factory()->create([
                'module_id' => $module->module_id, 'field_name' => $name, 'field_type' => $type, 'is_required' => false,
            ]);
        }

        $csv = "\xEF\xBB\xBFpo_number,amount,status,quantity,ordered_on\n"
            ."  PO-1 ,\"₱38,000.50\",DRAFT,\"1,200\",05/03/2026\n"
            ."PO-1,PHP 38000.50,draft,1200,\"Mar 5, 2026\"\n"   // same as row 1 once cleaned
            ."PO-2,500,aproved,N/A,5-Mar-26\n"
            ."PO-3,null,draft,1,2026-03-05\n"
            ."PO-4,abc,draft,1,2026-03-05\n"
            ."PO-5,\"1,50\",draft,1,12/25/2026\n"
            .",,,,\n";
        $upload = fn () => ['import_file' => UploadedFile::fake()->createWithContent('dirty.csv', $csv)];
        $url = "/api/v1/modules/{$module->module_id}";
        $this->actingAs($admin, 'sanctum');

        $preview = $this->post("{$url}/pipeline/validate", $upload(), ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.valid_count', 2)
            ->assertJsonPath('data.duplicate_count', 1)
            ->assertJsonPath('data.valid_rows.0', [
                'po_number' => 'PO-1', 'amount' => 38000.5, 'status' => 'draft', 'quantity' => 1200, 'ordered_on' => '2026-03-05',
            ])
            ->assertJsonPath('data.valid_rows.1.status', 'approved')
            ->assertJsonPath('data.valid_rows.1.quantity', null)
            ->assertJsonPath('data.valid_rows.1.ordered_on', '2026-03-05');

        $this->assertSame([4, 5, 6, 7], array_column($preview->json('data.errors'), 'row'));
        $this->assertSame(["Field 'amount' is required."], $preview->json('data.errors.0.errors'));
        $this->assertCount(2, $preview->json('data.errors.2.errors'));
        $this->assertDatabaseCount('module_records', 0);
        $this->assertSame([], Storage::allFiles());

        $this->post("{$url}/import", $upload(), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.imported_count', 2)
            ->assertJsonPath('data.rejected_count', 4);

        $this->assertDatabaseCount('module_records', 2);
        $this->assertSame(38000.5, ModuleRecord::where('aggregate_key', 'PO-1')->sole()->payload['amount']);

        $folder = "imports/{$module->module_id}";
        $this->assertSame($csv, Storage::get(Storage::files($folder)[0]));
        $this->assertStringContainsString('PO-1,38000.5,draft,1200,2026-03-05', Storage::get(Storage::files("{$folder}/cleaned")[0]));
        $this->assertStringContainsString('rejected_because', Storage::get(Storage::files("{$folder}/rejected")[0]));
    }

    public function test_status_typos_are_fixed_without_changing_the_meaning(): void
    {
        $module = $this->createPurchasingModule();
        $module->fields()->where('field_name', 'status')->update(['enum_options' => ['Paid', 'Check', 'Net 30', 'N/A']]);
        $clean = fn (string $status) => app(RecordCleaningService::class)->clean($module->fresh('fields'), ['status' => $status])['status'];

        $this->assertSame('Check', $clean('Cehck'));
        $this->assertSame('Net 30', $clean('net30'));
        $this->assertSame('N/A', $clean('N/A'));
        $this->assertSame('Unpaid', $clean('Unpaid'));
        $this->assertSame('Net 60', $clean('Net 60'));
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

        // ME-01: employee sees every record of their department's module
        $this->actingAs($employeeA, 'sanctum')
            ->getJson("/api/v1/modules/{$module->module_id}/records")
            ->assertOk()
            ->assertJsonCount(2, 'data');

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
