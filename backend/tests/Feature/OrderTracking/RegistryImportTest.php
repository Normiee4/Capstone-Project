<?php

namespace Tests\Feature\OrderTracking;

use App\Models\Module;
use App\Models\ModuleRecord;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\ImportFailure;
use App\Models\OrderTracking\PurchaseOrder;
use App\Models\OrderTracking\StageEvent;
use App\Models\Role;
use App\Models\User;
use App\Modules\OrderTracking\Services\DealImportService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\ModuleRegistry\FakesBitrix24;
use Tests\TestCase;

class RegistryImportTest extends TestCase
{
    use CreatesCatalog;
    use FakesBitrix24;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->setUpBitrix24();
        $this->travelTo('2026-12-20 10:00:00');
    }

    /**
     * Retrying an import is a head's (tracking.import.retry); super admins are read-only in Order Tracking (v7.2).
     */
    private function importer(): User
    {
        return User::factory()->create(['role_id' => Role::where('role_name', 'dept_head')->value('role_id')]);
    }

    /**
     * Uploading a CSV to the registry module is module management (modules.manage).
     */
    private function moduleAdmin(): User
    {
        return User::factory()->create(['role_id' => Role::where('role_name', 'super_admin')->value('role_id')]);
    }

    /** @param  array<string, mixed>  $values */
    private function record(Module $module, string $id, array $values = [], string $status = 'open'): ModuleRecord
    {
        return $module->records()->create([
            'department_id' => $module->department_id,
            'external_id' => $id,
            'aggregate_key' => "Deal #{$id}",
            'status' => $status,
            'source' => 'import',
            'payload' => $values + [
                'id' => $id,
                'Title' => "Deal #{$id}",
                'stage' => 'Deal won',
                'client_id' => '7',
                'client_name' => 'Sample Corp',
                'items' => [['product_name' => 'Router', 'quantity' => 2, 'unit_price' => '150.25']],
            ],
        ]);
    }

    private function runImport(): void
    {
        $this->artisan('order-tracking:import-records')->assertSuccessful();
    }

    public function test_ac121_and_ac226_a_won_bitrix_deal_becomes_a_deal_with_client_details(): void
    {
        $this->dealsModule();
        $this->fakeBitrix(['101' => ['STAGE_ID' => 'C5:NEW']]);

        $this->artisan('modules:sync');
        $this->runImport();
        $this->runImport();

        $deal = Deal::sole();
        $this->assertSame([
            'Deal #101', '101', '7', 'Sample Corp', 'Sam Sample', '000-111', 'buyer@sample.test', '1 Test St, Manila', 'Alex Agent',
        ], array_values($deal->only([
            'deal_number', 'bitrix_deal_id', 'bitrix_client_ref', 'client_name', 'client_contact', 'client_phone', 'client_email', 'client_address', 'sales_agent',
        ])));
        $this->assertSame(['Cable', 'Router'], $deal->items()->orderBy('product_name')->pluck('product_name')->all());
        $this->assertSame('150.25', (string) $deal->items()->where('product_name', 'Router')->value('unit_price'));
        $this->assertSame('in_progress', $deal->stages()->where('stage', 'accounting')->value('status'));
        $this->assertSame(1, StageEvent::where('event_type', 'deal.imported')->count());
        $this->assertSame(0, StageEvent::where('event_type', 'bitrix.write_back')->count());

        $this->actingAs($this->importer(), 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}")
            ->assertOk()
            ->assertJsonPath('data.client', [
                'name' => 'Sample Corp',
                'contact' => 'Sam Sample',
                'phone' => '000-111',
                'email' => 'buyer@sample.test',
                'address' => '1 Test St, Manila',
            ])
            ->assertJsonPath('data.sales_agent', 'Alex Agent');
    }

    public function test_ac227_only_won_csv_rows_become_deals(): void
    {
        Storage::fake();
        $module = $this->dealsModule(['type' => 'native', 'connection_status' => 'n/a', 'connection_config' => null]);
        $csv = implode("\n", [
            'id,Title,stage,client_id,items',
            "901,Deal #901,\u{200B}deal  won,7,2 x Router @ 150.25",
            '902,Deal #902,Proposal,7,1 x Router @ 10',
        ]);
        $this->actingAs($this->moduleAdmin(), 'sanctum')->postJson("/api/v1/modules/{$module->module_id}/import", [
            'import_file' => UploadedFile::fake()->createWithContent('deals.csv', $csv),
        ])->assertCreated();

        $this->runImport();
        $this->runImport();

        $this->assertSame('901', Deal::sole()->bitrix_deal_id);
        $this->assertSame(0, ImportFailure::count());

        $waiting = $module->records()->where('external_id', '902')->sole();
        $waiting->update(['payload' => ['stage' => 'Deal won'] + $waiting->payload]);
        $this->runImport();
        $this->assertSame(2, Deal::count());
    }

    public function test_ac228_a_failed_record_is_tried_again_only_after_it_changes(): void
    {
        $module = $this->dealsModule();
        $record = $this->record($module, '101', ['client_id' => null]);

        $this->travel(1)->minutes();
        $this->runImport();
        $this->travel(1)->minutes();
        $this->runImport();

        $failure = ImportFailure::sole();
        $this->assertSame(['RequiredFields', 'needs_fixing', 1], [$failure->failed_check, $failure->status, $failure->attempts]);
        $this->assertSame(1, StageEvent::where('event_type', 'check.failed')->count());

        $record->update(['payload' => ['client_id' => '7'] + $record->payload]);
        $this->travel(1)->minutes();
        $this->runImport();

        $this->assertSame('resolved', $failure->fresh()->status);
        $this->assertSame(1, Deal::count());
    }

    public function test_ac229_and_ac234_client_details_are_filled_once(): void
    {
        $module = $this->dealsModule();
        $record = $this->record($module, '101');
        $old = Deal::create([
            'deal_number' => 'Deal #102',
            'bitrix_deal_id' => '102',
            'bitrix_client_ref' => '7',
            'status' => 'active',
            'imported_at' => now(),
        ]);
        $oldRecord = $this->record($module, '102');
        $this->runImport();
        $this->assertSame('Sample Corp', $old->fresh()->client_name);

        foreach ([$record, $oldRecord] as $changed) {
            $changed->update(['payload' => ['client_name' => 'Changed', 'items' => []] + $changed->payload]);
        }
        $this->travel(1)->minutes();
        $this->runImport();

        $this->assertSame(['Sample Corp'], Deal::distinct()->pluck('client_name')->all());
        $this->assertSame(1, Deal::where('bitrix_deal_id', '101')->sole()->items()->count());
        $this->assertSame(2, Deal::count());
        $this->assertSame(0, ImportFailure::count());
    }

    public function test_ac230_other_modules_and_archived_records_create_nothing(): void
    {
        $this->record($this->dealsModule(['status' => 'inactive']), '101');
        $this->record($this->bitrixModule(), '102');
        $this->record($this->dealsModule(), '103', status: 'archived');

        $this->runImport();

        $this->assertSame([0, 0], [Deal::count(), ImportFailure::count()]);
    }

    public function test_ac231_a_title_that_is_too_long_does_not_stop_the_others(): void
    {
        $module = $this->dealsModule();
        $this->record($module, '101', ['Title' => str_repeat('x', 101)]);
        $this->record($module, '102', ['client_address' => str_repeat('a', 600)]);

        $this->runImport();

        $this->assertSame('RequiredFields', ImportFailure::sole()->failed_check);
        $this->assertSame(500, mb_strlen(Deal::sole()->client_address));
    }

    public function test_ac128_retry_reads_the_latest_bitrix_data(): void
    {
        $module = $this->dealsModule();
        $this->fakeBitrix(['101' => ['ROWS' => []]]);
        $this->artisan('modules:sync');
        $this->runImport();
        $failure = ImportFailure::sole();
        $url = "/api/v1/order-tracking/import-failures/{$failure->import_failure_id}/retry";
        $this->actingAs($this->importer(), 'sanctum');

        $this->fakeBitrix([], ['*' => Http::response([], 500)]);
        $this->postJson($url)->assertStatus(503);
        $this->assertSame(1, $failure->fresh()->attempts);

        $this->fakeBitrix(['101' => ['TITLE' => 'Deal #101 Updated']]);
        $this->postJson($url)->assertOk();

        $this->assertSame('Deal #101 Updated', Deal::sole()->deal_number);
        $this->assertSame(2, Deal::sole()->items()->count());
        $this->assertSame('resolved', $failure->fresh()->status);
        $this->assertSame('Deal #101 Updated', $module->records()->sole()->aggregate_key);
    }

    public function test_retry_uses_the_record_when_it_did_not_come_from_bitrix(): void
    {
        $module = $this->dealsModule();
        $record = $this->record($module, '101', ['items' => []]);
        $this->runImport();
        $record->update(['payload' => ['items' => [['product_name' => 'Cable', 'quantity' => 1, 'unit_price' => 5]]] + $record->payload]);

        $this->actingAs($this->importer(), 'sanctum')
            ->postJson('/api/v1/order-tracking/import-failures/'.ImportFailure::sole()->import_failure_id.'/retry')
            ->assertOk();

        $this->assertSame('5.00', (string) Deal::sole()->items()->value('unit_price'));
    }

    public function test_ac126_and_ac127_zero_prices_need_a_total_above_zero(): void
    {
        $payload = fn (string $id, string $price) => [
            'bitrix_deal_id' => $id,
            'deal_number' => "Deal #{$id}",
            'bitrix_client_ref' => '7',
            'stage_name' => 'Deal won',
            'client_exists' => true,
            'items' => [
                ['product_name' => 'Free item', 'quantity' => 1, 'unit_price' => '0.00'],
                ['product_name' => 'Other item', 'quantity' => 1, 'unit_price' => $price],
            ],
        ];

        $this->assertInstanceOf(Deal::class, app(DealImportService::class)->import($payload('126', '100.00')));
        foreach (['127' => '0.00', '128' => '-1.00'] as $id => $price) {
            $failure = app(DealImportService::class)->import($payload((string) $id, $price));
            $this->assertInstanceOf(ImportFailure::class, $failure);
            $this->assertSame('ItemLines', $failure->failed_check);
        }
    }

    public function test_ac232_items_suggest_a_catalog_product(): void
    {
        $used = $this->product();
        $used->update(['description' => 'Something else']);
        $same = $this->product();
        $same->update(['description' => 'iphone 13   Screen']);
        foreach ([1, 2] as $ignored) {
            $this->product()->update(['description' => 'Twin part']);
        }

        $names = ['Used before', 'iPhone 13 screen', 'Twin part', 'Unknown'];
        $items = array_map(fn (string $name) => ['product_name' => $name, 'quantity' => 1, 'unit_price' => '10.00'], $names);
        $import = fn (string $id) => app(DealImportService::class)->import([
            'bitrix_deal_id' => $id,
            'deal_number' => "Deal #{$id}",
            'bitrix_client_ref' => '7',
            'stage_name' => 'Deal won',
            'client_exists' => true,
            'items' => $items,
        ]);
        $earlier = $import('1');
        $order = PurchaseOrder::create([
            'deal_id' => $earlier->deal_id,
            'po_number' => 'PO-1',
            'source_type' => 'customer_order',
            'status' => 'generated',
        ]);
        $order->items()->create([
            'deal_item_id' => $earlier->items()->where('product_name', 'Used before')->value('deal_item_id'),
            'product_id' => $used->product_id,
            'description' => $used->description,
            'quantity_ordered' => 1,
            'unit_cost' => 5,
            'total' => 5,
        ]);

        $response = $this->actingAs($this->importer(), 'sanctum')
            ->getJson('/api/v1/order-tracking/deals/'.$import('2')->deal_id)
            ->assertOk();

        $suggested = collect($response->json('data.items'))->pluck('suggested_product.product_id', 'product_name')->all();
        $this->assertSame([
            'Used before' => $used->product_id,
            'iPhone 13 screen' => $same->product_id,
            'Twin part' => null,
            'Unknown' => null,
        ], $suggested);
        $this->assertSame(
            ['product_id', 'item_code', 'description'],
            array_keys($response->json('data.items.0.suggested_product')),
        );
    }

    public function test_ac233_the_list_finds_deals_by_client_name(): void
    {
        $module = $this->dealsModule();
        $this->record($module, '101');
        $this->record($module, '102', ['client_name' => 'Other Trading']);
        $this->runImport();

        $this->actingAs($this->importer(), 'sanctum');
        $this->getJson('/api/v1/order-tracking/deals?q=trading')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.client_name', 'Other Trading');
        $this->getJson('/api/v1/order-tracking/deals?q=101')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/order-tracking/deals?q=trading&status=completed')->assertJsonCount(0, 'data');
    }
}
