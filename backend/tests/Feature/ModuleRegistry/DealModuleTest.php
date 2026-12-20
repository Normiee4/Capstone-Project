<?php

namespace Tests\Feature\ModuleRegistry;

use App\Models\Department;
use App\Models\Module;
use App\Models\ModuleSyncRun;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DealModuleTest extends TestCase
{
    use FakesBitrix24;
    use RefreshDatabase;

    private const ROUTER = ['product_name' => 'Router', 'quantity' => 2, 'unit_price' => '150.25'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        Storage::fake();
    }

    private function actingAsRole(string $role, ?Department $department = null): User
    {
        $user = User::factory()->create([
            'role_id' => Role::where('role_name', $role)->value('role_id'),
            'department_id' => $department?->department_id ?? Department::factory()->create()->department_id,
        ]);
        $this->actingAs($user, 'sanctum');

        return $user;
    }

    /** @return array<string, mixed> */
    private function row(string $id, array $values = []): array
    {
        return $values + ['id' => $id, 'Title' => "Deal #{$id}", 'stage' => 'Deal won', 'client_id' => '7', 'items' => [self::ROUTER]];
    }

    private function importCsv(Module $module, string $csv)
    {
        return $this->postJson("/api/v1/modules/{$module->module_id}/import", [
            'import_file' => UploadedFile::fake()->createWithContent('deals.csv', $csv),
        ]);
    }

    public function test_turning_it_on_adds_the_missing_fields_and_keeps_the_others(): void
    {
        $this->actingAsRole('super_admin');
        $module = Module::factory()->create();
        $url = "/api/v1/modules/{$module->module_id}";

        $this->putJson($url, ['creates_deals' => true, 'fields' => [
            ['field_name' => 'Title', 'field_type' => 'text'],
            ['field_name' => 'Items', 'field_type' => 'text'],
            ['field_name' => 'notes', 'field_type' => 'text'],
        ]])->assertOk()->assertJsonPath('data.creates_deals', true);

        $fields = $module->fields()->get()->pluck('field_type', 'field_name')->all();
        $this->assertSame(['Title', 'Items', 'notes'], array_slice(array_keys($fields), 0, 3));
        $this->assertSame('items', $fields['Items']);
        $this->assertArrayNotHasKey('title', $fields);
        foreach (['id', 'stage', 'client_id', 'client_name', 'client_contact', 'client_phone', 'client_email', 'client_address', 'sales_agent'] as $name) {
            $this->assertArrayHasKey($name, $fields);
        }
        $this->assertTrue($module->fields()->where('field_name', 'id')->value('is_required') == true);

        // Removing a needed field adds it back.
        $this->putJson($url, ['fields' => [['field_name' => 'notes', 'field_type' => 'text']]])->assertOk();
        $this->assertSame(12, $module->fields()->count());
    }

    public function test_existing_records_get_their_deal_id_and_item_list(): void
    {
        $this->actingAsRole('super_admin');
        $module = Module::factory()->create();
        $module->fields()->createMany([['field_name' => 'id', 'field_type' => 'text'], ['field_name' => 'items', 'field_type' => 'text']]);
        foreach (['2 x Router @ 150.25', 'two routers'] as $index => $items) {
            $module->records()->create([
                'department_id' => $module->department_id,
                'payload' => ['id' => 301 + $index, 'items' => $items],
            ]);
        }

        $this->putJson("/api/v1/modules/{$module->module_id}", ['creates_deals' => true])->assertOk();

        [$first, $second] = $module->records()->orderBy('record_id')->get();
        $this->assertSame(['301', '302'], [$first->external_id, $second->external_id]);
        $this->assertEquals([self::ROUTER], $first->payload['items']);
        $this->assertSame('two routers', $second->payload['items']);
    }

    public function test_csv_items_are_read_as_a_list_or_rejected(): void
    {
        $this->actingAsRole('super_admin');
        $module = $this->dealsModule();

        $response = $this->importCsv($module, implode("\n", [
            'id,Title,stage,client_id,items',
            '401,Deal #401,Deal won,7,"2 x Router @ 150.25; 1 x Cable 2 x 5m @ ₱1,010"',
            '402,Deal #402,Deal won,7,"1 x Router"',
            '403,Deal #403,Deal won,7,"1 x Router; spare @ 10"',
            ',Deal #404,Deal won,7,"1 x Router @ 10"',
        ]))->assertCreated();

        $response->assertJsonPath('data.imported_count', 1)->assertJsonPath('data.rejected_count', 3);
        $this->assertStringContainsString('items', $response->json('data.errors.0.errors.0'));
        $record = $module->records()->sole();
        $this->assertSame(['401', 'Deal #401', 'import'], [$record->external_id, $record->aggregate_key, $record->source]);
        $this->assertEquals([
            self::ROUTER,
            ['product_name' => 'Cable 2 x 5m', 'quantity' => 1, 'unit_price' => '1010.00'],
        ], $record->payload['items']);

        $cleaned = collect(Storage::allFiles())->first(fn (string $path) => str_contains($path, '/cleaned/'));
        $this->assertStringContainsString('2 x Router @ 150.25; 1 x Cable 2 x 5m @ 1010.00', Storage::get($cleaned));
    }

    public function test_json_items_must_be_complete(): void
    {
        $this->actingAsRole('super_admin');
        $module = $this->dealsModule();

        foreach ([
            'text',
            [['product_name' => 'Router']],
            [['product_name' => '', 'quantity' => 1, 'unit_price' => 1]],
            [['product_name' => 'Router', 'quantity' => 'two', 'unit_price' => 1]],
            [['product_name' => 'Router', 'quantity' => 1, 'unit_price' => '1.999']],
            [['product_name' => str_repeat('x', 256), 'quantity' => 1, 'unit_price' => 1]],
        ] as $items) {
            $this->postJson("/api/v1/modules/{$module->module_id}/records", ['payload' => $this->row('501', ['items' => $items])])
                ->assertUnprocessable();
        }
        $this->assertSame(0, $module->records()->count());
    }

    public function test_importing_a_known_deal_updates_its_record(): void
    {
        $this->actingAsRole('super_admin');
        $module = $this->dealsModule();
        $url = "/api/v1/modules/{$module->module_id}/import";

        $this->postJson($url, ['records' => [$this->row('601', ['client_name' => 'Sample Corp']), $this->row('602')]])->assertCreated();
        $module->records()->where('external_id', '602')->update(['status' => 'archived']);

        $response = $this->postJson($url, ['records' => [
            $this->row('601', ['client_id' => '8']),
            $this->row('602'),
            $this->row('603'),
            $this->row('603', ['client_id' => '9']),
        ]])->assertCreated();

        $response->assertJsonPath('data.imported_count', 2)->assertJsonPath('data.rejected_count', 2);
        $this->assertSame([2, 4], array_column($response->json('data.errors'), 'row'));
        $this->assertSame(3, $module->records()->count());
        $updated = $module->records()->where('external_id', '601')->sole();
        $this->assertSame(['8', 'Sample Corp'], [$updated->payload['client_id'], $updated->payload['client_name']]);
    }

    public function test_a_single_record_cannot_repeat_or_change_its_deal_id(): void
    {
        $this->actingAsRole('super_admin');
        $module = $this->dealsModule();
        $url = "/api/v1/modules/{$module->module_id}/records";

        $record = $this->postJson($url, ['payload' => $this->row('701')])->assertCreated()->json('data.record_id');
        $this->postJson($url, ['payload' => $this->row('701')])->assertUnprocessable();
        $this->postJson($url, ['payload' => $this->row(str_repeat('7', 51))])->assertUnprocessable();
        $this->putJson("{$url}/{$record}", ['payload' => $this->row('702')])->assertUnprocessable();
        $this->putJson("{$url}/{$record}", ['payload' => $this->row('701', ['client_id' => '8'])])->assertOk();

        $this->assertSame('701', $module->records()->sole()->external_id);
    }

    public function test_only_users_who_may_import_deals_can_change_these_records(): void
    {
        $module = $this->dealsModule();
        $plain = Module::factory()->create(['department_id' => $module->department_id]);
        $url = "/api/v1/modules/{$module->module_id}";
        $row = ['records' => [$this->row('801')]];

        $employee = $this->actingAsRole('employee', $module->department);
        $this->postJson("{$url}/import", $row)->assertForbidden();
        $this->postJson("{$url}/records", ['payload' => $this->row('801')])->assertForbidden();
        $this->postJson("/api/v1/modules/{$plain->module_id}/records", ['payload' => ['note' => 'ok']])->assertCreated();
        $record = $module->records()->create([
            'department_id' => $module->department_id,
            'assigned_to' => $employee->id,
            'payload' => $this->row('802'),
        ]);
        $this->putJson("{$url}/records/{$record->record_id}", ['payload' => $this->row('802')])->assertForbidden();

        $this->actingAsRole('dept_head', $module->department);
        $this->postJson("{$url}/import", $row)->assertCreated();
    }

    public function test_only_module_managers_see_the_sync_history(): void
    {
        $module = $this->dealsModule();
        foreach (range(1, 12) as $count) {
            ModuleSyncRun::create([
                'module_id' => $module->module_id,
                'status' => 'success',
                'found_count' => $count,
                'started_at' => now(),
                'finished_at' => now(),
            ]);
        }
        $url = "/api/v1/modules/{$module->module_id}/sync-runs";

        $this->getJson($url)->assertUnauthorized();
        $this->actingAsRole('dept_head', $module->department);
        $this->getJson($url)->assertForbidden();
        $this->actingAsRole('super_admin');
        $this->getJson($url)->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('data.0.found_count', 12)
            ->assertJsonStructure(['data' => [['sync_run_id', 'status', 'found_count', 'added_count', 'updated_count', 'rejected_count', 'message', 'started_at', 'finished_at']]]);
    }
}
