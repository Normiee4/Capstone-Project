<?php

namespace Tests\Feature\ModuleRegistry;

use App\Models\AuditLog;
use App\Models\Module;
use App\Models\OrderTracking\Deal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ModuleSyncTest extends TestCase
{
    use RefreshDatabase;

    private const FAKE_WEBHOOK = 'https://crm.example.test/rest/999/fake-token';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.bitrix24.webhook_url', self::FAKE_WEBHOOK);
        Http::preventStrayRequests();
    }

    /** @param  array<string, mixed>  $deal  Bitrix24 values for deal 101 */
    private function fakeBitrix(array $deal = [], bool $canReadUsers = true): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            '*/crm.deal.fields*' => Http::response(['result' => [
                'UF_OLD' => ['type' => 'string', 'listLabel' => 'Supplier Name'],
                'UF_NEW' => ['type' => 'string', 'listLabel' => 'Supplier Name '],
                'UF_TERMS' => ['type' => 'enumeration', 'listLabel' => 'Payment Terms', 'items' => [['ID' => '45', 'VALUE' => 'COD']]],
                'UF_FILE' => ['type' => 'file', 'listLabel' => 'Company PO'],
            ]]),
            '*/crm.deal.list*' => Http::response(['result' => [$deal + ['ID' => '101', 'COMPANY_ID' => '7', 'CONTACT_ID' => '8', 'ASSIGNED_BY_ID' => '9']]]),
            '*/user.get*' => $canReadUsers
                ? Http::response(['result' => [['ID' => '9', 'NAME' => 'Alex', 'LAST_NAME' => 'Agent']]])
                : Http::response(['error' => 'insufficient_scope'], 401),
            '*/crm.company.list*' => Http::response(['result' => [['ID' => '7', 'TITLE' => 'Sample Corp']]]),
            '*/crm.contact.list*' => Http::response(['result' => [
                ['ID' => '8', 'NAME' => 'Sam', 'LAST_NAME' => 'Sample', 'PHONE' => [['VALUE' => '000-111']]],
            ]]),
            '*/crm.requisite.list*' => Http::response(['result' => [['ID' => '70', 'ENTITY_ID' => '7']]]),
            '*/crm.address.list*' => Http::response(['result' => [['ENTITY_ID' => '70', 'ADDRESS_1' => '1 Test St', 'CITY' => 'Manila']]]),
        ]);
    }

    private function dealsModule(array $attributes = [], string $interval = '15m'): Module
    {
        $module = Module::factory()->create($attributes + [
            'type' => 'external',
            'connection_status' => 'connected',
            'connection_config' => ['endpoint' => self::FAKE_WEBHOOK.'/', 'sync_interval' => $interval],
        ]);
        $module->fields()->createMany([
            ['field_name' => 'Title', 'field_type' => 'text', 'is_required' => true],
            ['field_name' => 'price', 'field_type' => 'amount'],
            ['field_name' => 'quantity', 'field_type' => 'amount'],
        ]);

        return $module;
    }

    private function deal(string $id): Deal
    {
        $deal = Deal::create([
            'deal_number' => "Deal #{$id}",
            'bitrix_deal_id' => $id,
            'bitrix_client_ref' => 'company-1',
            'status' => 'active',
            'imported_at' => now(),
        ]);
        $deal->items()->createMany([
            ['product_name' => 'Router', 'quantity' => 2, 'unit_price' => '150.25'],
            ['product_name' => 'Cable', 'quantity' => 3, 'unit_price' => '10.00'],
        ]);

        return $deal;
    }

    public function test_sync_adds_each_deal_once_and_leaves_archived_ones(): void
    {
        $this->fakeBitrix();
        $module = $this->dealsModule();
        $this->deal('101');

        $this->artisan('modules:sync')->assertSuccessful();

        $record = $module->records()->sole();
        $this->assertSame('api', $record->source);
        $this->assertSame('Deal #101', $record->aggregate_key);
        $this->assertEquals(['Title' => 'Deal #101', 'price' => 330.5, 'quantity' => 5], $record->payload);

        $record->update(['status' => 'archived']);
        $this->deal('102');
        $this->artisan('modules:sync')->assertSuccessful();

        $this->assertSame(2, $module->records()->count());
        $this->assertSame('archived', $record->fresh()->status);
    }

    public function test_sync_fills_client_and_supplier_fields_and_follows_bitrix_changes(): void
    {
        $module = $this->dealsModule();
        $module->fields()->createMany(array_map(
            fn (string $name) => ['field_name' => $name, 'field_type' => 'text'],
            ['items', 'client_name', 'client_contact', 'client_phone', 'client_address', 'sales_agent', 'Supplier Name', 'payment_terms', 'company_po', 'notes'],
        ));
        $this->deal('101');

        $this->fakeBitrix(['UF_TERMS' => '45', 'UF_FILE' => ['url' => 'secret-link']]);
        $this->artisan('modules:sync');

        $record = $module->records()->sole();
        $this->assertEquals([
            'Title' => 'Deal #101',
            'price' => 330.5,
            'quantity' => 5,
            'items' => '2 x Router @ 150.25; 3 x Cable @ 10.00',
            'client_name' => 'Sample Corp',
            'client_contact' => 'Sam Sample',
            'client_phone' => '000-111',
            'client_address' => '1 Test St, Manila',
            'sales_agent' => 'Alex Agent',
            'Supplier Name' => null,
            'payment_terms' => 'COD',
        ], $record->payload);

        $record->update(['status' => 'in_progress', 'payload' => $record->payload + ['notes' => 'Call first']]);
        $this->fakeBitrix(['UF_NEW' => ['Supplier A', 'Supplier B']], canReadUsers: false);
        $this->artisan('modules:sync');
        $this->artisan('modules:sync');

        $record->refresh();
        $this->assertSame('Supplier A, Supplier B', $record->payload['Supplier Name']);
        $this->assertSame('Alex Agent', $record->payload['sales_agent']);
        $this->assertSame('Call first', $record->payload['notes']);
        $this->assertSame('in_progress', $record->status);
        $this->assertDatabaseCount('module_records', 1);
        $this->assertSame(1, AuditLog::where('event', 'record.updated')->count());
    }

    public function test_failed_bitrix_read_changes_nothing(): void
    {
        $this->dealsModule();
        $this->deal('101');
        Http::fake(['*' => Http::response([], 500)]);

        $this->artisan('modules:sync')->assertSuccessful();

        $this->assertDatabaseCount('module_records', 0);
    }

    public function test_scheduled_sync_follows_the_module_interval(): void
    {
        $this->fakeBitrix();
        $quarterHour = $this->dealsModule();
        $hourly = $this->dealsModule(interval: '1h');
        $this->deal('101');

        $this->travelTo('2026-12-20 10:14:30');
        $this->artisan('modules:sync --due');
        $this->assertSame(0, $quarterHour->records()->count());

        $this->travelTo('2026-12-20 10:15:30');
        $this->artisan('modules:sync --due');
        $this->assertSame(1, $quarterHour->records()->count());
        $this->assertSame(0, $hourly->records()->count());

        $this->travelTo('2026-12-20 11:00:30');
        $this->artisan('modules:sync --due');
        $this->assertSame(1, $hourly->records()->count());
    }

    public function test_sync_skips_modules_that_are_off_or_use_another_system(): void
    {
        $this->dealsModule(['status' => 'inactive']);
        $this->dealsModule(['connection_status' => 'disconnected']);
        $this->dealsModule(['connection_config' => ['endpoint' => 'https://erp.example.test/api']]);
        $this->deal('101');

        $this->artisan('modules:sync')->assertSuccessful();

        $this->assertDatabaseCount('module_records', 0);
    }
}
