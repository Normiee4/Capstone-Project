<?php

namespace Tests\Feature\ModuleRegistry;

use App\Models\Department;
use App\Models\Module;
use App\Models\ModuleRecord;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DealModuleMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = '2026_12_21_000001_route_deals_through_module_registry';

    public function test_existing_modules_and_records_survive_the_migration_and_its_rollback(): void
    {
        $migration = require database_path('migrations/'.self::MIGRATION.'.php');
        $migration->down();
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();
        $this->assertFalse(Schema::hasTable('module_sync_runs'));

        $department = Department::factory()->create()->department_id;
        $bitrix = $this->oldModule($department, 'deals', ['endpoint' => 'https://crm.example.test/rest/9/fake-token/', 'sync_interval' => '1h']);
        $other = $this->oldModule($department, 'erp', ['endpoint' => 'https://erp.example.test/api']);
        $plain = $this->oldModule($department, 'plain', null);
        foreach (['Title' => 'text', 'items' => 'text', 'client_name' => 'text'] as $name => $type) {
            DB::table('module_fields')->insert(['module_id' => $bitrix, 'field_name' => $name, 'field_type' => $type]);
        }
        $deal = DB::table('deals')->insertGetId([
            'deal_number' => 'Deal #1', 'bitrix_deal_id' => '101', 'bitrix_client_ref' => '7', 'imported_at' => now(),
        ]);
        DB::table('deal_items')->insert(['deal_id' => $deal, 'product_name' => 'Cable; 5 m', 'quantity' => 2, 'unit_price' => '10.50']);
        $linked = $this->oldRecord($bitrix, $department, 'api', ['Title' => 'Deal #1', 'items' => '2 x Cable; 5 m @ 10.50', 'client_name' => 'Sample Corp']);
        $manual = $this->oldRecord($bitrix, $department, 'manual', ['Title' => 'Deal #1', 'items' => 'my note']);

        Artisan::call('migrate', ['--force' => true]);

        $module = Module::findOrFail($bitrix);
        $this->assertTrue($module->creates_deals);
        $this->assertSame('https://crm.example.test/rest/9/fake-token/', $module->connection_config['endpoint']);
        $this->assertSame('1h', $module->connection_config['sync_interval']);
        $this->assertStringNotContainsString('fake-token', DB::table('modules')->where('module_id', $bitrix)->value('connection_config'));
        $this->assertFalse(Module::findOrFail($other)->creates_deals);
        $this->assertNull(Module::findOrFail($plain)->connection_config);
        $fields = $module->fields()->pluck('field_type', 'field_name')->all();
        $this->assertSame('items', $fields['items']);
        $this->assertArrayHasKey('client_id', $fields);
        $this->assertCount(11, $fields);

        $record = ModuleRecord::findOrFail($linked);
        $this->assertSame('101', $record->external_id);
        $this->assertSame(['101', 'Deal won', '7'], [$record->payload['id'], $record->payload['stage'], $record->payload['client_id']]);
        $this->assertEquals([['product_name' => 'Cable; 5 m', 'quantity' => 2, 'unit_price' => '10.50']], $record->payload['items']);
        $this->assertSame('my note', ModuleRecord::findOrFail($manual)->payload['items']);

        Artisan::call('order-tracking:import-records');
        $this->assertSame('Sample Corp', DB::table('deals')->where('deal_id', $deal)->value('client_name'));
        $this->assertSame(1, DB::table('deals')->count());

        $migration->down();

        $this->assertSame(
            'https://crm.example.test/rest/9/fake-token/',
            json_decode(DB::table('modules')->where('module_id', $bitrix)->value('connection_config'), true)['endpoint'],
        );
        $this->assertSame('text', DB::table('module_fields')->where('module_id', $bitrix)->where('field_name', 'items')->value('field_type'));
        $this->assertSame('2 x Cable; 5 m @ 10.50', json_decode(DB::table('module_records')->where('record_id', $linked)->value('payload'), true)['items']);

        $migration->up();
    }

    private function oldModule(int $department, string $key, ?array $config): int
    {
        return DB::table('modules')->insertGetId([
            'department_id' => $department,
            'name' => $key,
            'address_key' => $key,
            'aggregate_record' => 'Deal',
            'type' => $config === null ? 'native' : 'external',
            'connection_status' => $config === null ? 'n/a' : 'connected',
            'connection_config' => $config === null ? null : json_encode($config),
        ]);
    }

    private function oldRecord(int $module, int $department, string $source, array $payload): int
    {
        return DB::table('module_records')->insertGetId([
            'module_id' => $module,
            'department_id' => $department,
            'aggregate_key' => $payload['Title'],
            'source' => $source,
            'payload' => json_encode($payload),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
