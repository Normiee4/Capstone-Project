<?php

namespace Tests\Feature\ModuleRegistry;

use App\Models\AuditLog;
use App\Models\Module;
use App\Models\ModuleSyncRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ModuleSyncTest extends TestCase
{
    use FakesBitrix24;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpBitrix24();
        $this->travelTo('2026-12-20 10:00:00');
    }

    public function test_sync_adds_each_won_deal_once_and_leaves_archived_ones(): void
    {
        $module = $this->bitrixModule();
        $this->fakeBitrix(['101' => []]);
        $this->artisan('modules:sync')->assertSuccessful();

        $record = $module->records()->sole();
        $this->assertSame('api', $record->source);
        $this->assertSame('101', $record->external_id);
        $this->assertSame('Deal #101', $record->aggregate_key);
        $this->assertEquals(['Title' => 'Deal #101', 'price' => 330.5, 'quantity' => 5], $record->payload);

        $record->update(['status' => 'archived']);
        $this->fakeBitrix(['101' => ['TITLE' => 'Renamed'], '102' => ['WON_AT' => '2026-12-20T10:00:00+00:00']]);
        $this->artisan('modules:sync')->assertSuccessful();

        $this->assertSame(2, $module->records()->count());
        $this->assertSame('archived', $record->fresh()->status);
        $this->assertSame('Deal #101', $record->fresh()->aggregate_key);
    }

    public function test_sync_fills_client_and_supplier_fields_and_follows_bitrix_changes(): void
    {
        $module = $this->bitrixModule();
        $module->fields()->createMany(array_map(
            fn (string $name) => ['field_name' => $name, 'field_type' => 'text'],
            ['items', 'client_name', 'client_contact', 'client_phone', 'client_address', 'sales_agent', 'Supplier Name', 'payment_terms', 'company_po', 'notes'],
        ));

        $this->fakeBitrix(['101' => ['UF_TERMS' => '45', 'UF_FILE' => ['url' => 'secret-link']]]);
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
        $this->fakeBitrix(
            ['101' => ['UF_NEW' => ['Supplier A', 'Supplier B']]],
            ['*/user.get*' => Http::response(['error' => 'insufficient_scope'], 401)],
        );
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

    public function test_item_lines_are_read_again_only_when_the_deal_changed(): void
    {
        $module = $this->dealsModule();
        $this->fakeBitrix(['101' => ['DATE_MODIFY' => '2026-12-20T09:00:00+00:00']]);
        $this->artisan('modules:sync');

        $rows = [['PRODUCT_NAME' => 'Switch', 'QUANTITY' => '1.0000', 'PRICE' => 99.9]];
        $this->fakeBitrix(['101' => ['DATE_MODIFY' => '2026-12-20T09:00:00+00:00', 'ROWS' => $rows]]);
        $this->artisan('modules:sync');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'productrows'));

        $this->fakeBitrix(['101' => ['DATE_MODIFY' => '2026-12-20T10:30:00+00:00', 'ROWS' => $rows]]);
        $this->travelTo('2026-12-20 10:45:00');
        $this->artisan('modules:sync');

        $this->assertEquals(
            [['product_name' => 'Switch', 'quantity' => 1, 'unit_price' => '99.90']],
            $module->records()->sole()->payload['items'],
        );

        $this->artisan('modules:sync');
        $this->assertCount(1, Http::recorded(fn ($request) => str_contains($request->url(), 'productrows')));
    }

    public function test_ac119_sync_reads_every_history_page(): void
    {
        $module = $this->bitrixModule();
        $item = fn (string $id) => ['ID' => '9'.$id, 'OWNER_ID' => $id, 'CREATED_TIME' => '2026-12-14T10:00:00+08:00', 'STAGE_ID' => 'WON'];
        $this->fakeBitrix(['101' => [], '102' => []], [
            '*/crm.stagehistory.list*' => Http::sequence()
                ->push(['result' => ['items' => [$item('101')]], 'next' => 50])
                ->push(['result' => ['items' => [$item('102')]], 'next' => 100])
                ->push(['result' => ['items' => []]]),
        ]);

        $this->artisan('modules:sync');

        $this->assertSame(['101', '102'], $module->records()->orderBy('external_id')->pluck('external_id')->all());
        $history = Http::recorded(fn ($request) => str_contains($request->url(), 'crm.stagehistory.list'))->map(fn ($pair) => $pair[0]->data());
        $this->assertCount(3, $history);
        $this->assertEquals([2, 'WON'], [$history[0]['entityTypeId'], $history[0]['filter']['STAGE_ID']]);
        $this->assertArrayHasKey('>=CREATED_TIME', $history[0]['filter']);
        $this->assertArrayNotHasKey('PAGE_SIZE', $history[0]);
        $this->assertEquals(50, $history[1]['start']);
    }

    public function test_ac120_and_ac133_older_deals_are_ignored_and_offsets_compared_as_instants(): void
    {
        $module = $this->bitrixModule();
        $this->fakeBitrix([
            '103' => ['WON_AT' => '2026-12-14T08:59:59+08:00'],
            '104' => ['WON_AT' => '2026-12-14T04:05:00+03:00'],
        ]);

        $this->artisan('modules:sync');

        $this->assertSame('104', $module->records()->sole()->external_id);
    }

    public function test_ac122_a_deal_listed_twice_is_saved_once(): void
    {
        $module = $this->bitrixModule();
        $item = ['ID' => '1', 'OWNER_ID' => 105, 'CREATED_TIME' => '2026-12-14T10:00:00+08:00', 'STAGE_ID' => 'WON'];
        $this->fakeBitrix(['105' => []], [
            '*/crm.stagehistory.list*' => Http::response(['result' => ['items' => [$item, ['ID' => '2'] + $item]]]),
        ]);

        $this->artisan('modules:sync');
        $this->artisan('modules:sync');

        $this->assertSame(1, $module->records()->count());
    }

    public function test_ac123_to_ac125_the_company_comes_before_the_contact(): void
    {
        $module = $this->dealsModule();
        $this->fakeBitrix([
            '201' => [],
            '202' => ['COMPANY_ID' => '0'],
            '203' => ['COMPANY_ID' => null, 'CONTACT_ID' => null],
        ]);

        $this->artisan('modules:sync');

        $records = $module->records()->get()->keyBy('external_id');
        $this->assertSame('7', $records['201']->payload['client_id']);
        $this->assertSame('8', $records['202']->payload['client_id']);
        $this->assertNull($records['203']->payload['client_id']);
        $this->assertSame('Deal won', $records['201']->payload['stage']);
    }

    public function test_ac132_a_failed_read_keeps_the_start_point(): void
    {
        $module = $this->bitrixModule();
        $this->fakeBitrix([]);
        $this->artisan('modules:sync');
        $this->assertSame('success', $this->lastRun($module)->status);

        foreach (['crm.stagehistory.list', 'crm.deal.list', 'crm.deal.productrows.get'] as $method) {
            $this->travel(15)->minutes();
            $this->fakeBitrix(
                ['101' => ['WON_AT' => '2026-12-20T10:05:00+00:00']],
                ["*/{$method}*" => Http::response(['error' => 'down'], 500)],
            );
            $this->artisan('modules:sync')->assertSuccessful();
            $this->assertSame('failed', $this->lastRun($module)->status);
            $this->assertSame(0, $module->records()->count());
        }

        $this->travel(15)->minutes();
        $this->fakeBitrix(['101' => ['WON_AT' => '2026-12-20T10:05:00+00:00']]);
        $this->artisan('modules:sync');

        Http::assertSent(fn ($request) => str_contains($request->url(), 'stagehistory')
            && str_starts_with($request->data()['filter']['>=CREATED_TIME'], '2026-12-20T09:55:00'));
        $this->assertSame(1, $module->records()->count());
    }

    public function test_ac132_a_deal_the_module_rejects_is_tried_again(): void
    {
        $module = $this->bitrixModule();
        $module->pipelineRules()->create(['field_name' => 'price', 'rule_type' => 'max', 'rule_value' => '100', 'is_active' => true]);
        $this->fakeBitrix(['101' => [], '102' => ['ROWS' => [['PRODUCT_NAME' => 'Cable', 'QUANTITY' => 1, 'PRICE' => '10']]]]);

        $this->artisan('modules:sync');

        $run = $this->lastRun($module);
        $this->assertSame(['partial', 2, 1, 1], [$run->status, $run->found_count, $run->added_count, $run->rejected_count]);

        $module->pipelineRules()->delete();
        $this->travel(15)->minutes();
        $this->artisan('modules:sync');

        $this->assertSame(2, $module->records()->count());
        $this->assertSame('success', $this->lastRun($module)->status);
    }

    public function test_without_a_start_date_the_run_fails_with_the_reason(): void
    {
        config()->set('services.bitrix24.import_from', '');
        $module = $this->bitrixModule();
        $this->fakeBitrix(['101' => []]);

        $this->artisan('modules:sync')->assertSuccessful();

        $this->assertStringContainsString('BITRIX24_IMPORT_FROM', $this->lastRun($module)->message);
        $this->assertDatabaseCount('module_records', 0);
    }

    public function test_old_runs_are_removed_but_the_last_successful_one_stays(): void
    {
        $module = $this->bitrixModule();
        $this->fakeBitrix([]);
        $this->artisan('modules:sync');
        $this->travel(1)->minutes();
        $this->artisan('modules:sync');
        $kept = $this->lastRun($module);

        $this->travel(40)->days();
        $this->fakeBitrix([], ['*/crm.stagehistory.list*' => Http::response([], 500)]);
        $this->artisan('modules:sync');

        $this->assertSame(2, ModuleSyncRun::count());
        $this->assertModelExists($kept);
    }

    public function test_ac129_the_url_is_encrypted_and_never_logged_or_returned(): void
    {
        Log::spy();
        $module = $this->bitrixModule();
        $this->fakeBitrix(['101' => []], ['*/crm.stagehistory.list*' => Http::response(['error' => self::FAKE_WEBHOOK], 500)]);

        $this->artisan('modules:sync');

        $stored = DB::table('modules')->where('module_id', $module->module_id)->value('connection_config');
        $this->assertStringNotContainsString('fake-token', $stored);
        $this->assertStringNotContainsString('crm.example.test', $stored);
        $this->assertStringNotContainsString('fake-token', (string) $this->lastRun($module)->message);
        Log::shouldHaveReceived('warning')->withArgs(
            fn (string $message, array $context = []) => ! str_contains($message.json_encode($context), 'fake-token'),
        );
    }

    public function test_an_unreadable_config_shows_as_empty_instead_of_breaking_the_page(): void
    {
        $module = $this->bitrixModule();
        DB::table('modules')->where('module_id', $module->module_id)->update(['connection_config' => 'made with another key']);

        $this->assertNull($module->fresh()->connection_config);
        $this->artisan('modules:sync')->assertSuccessful();
    }

    public function test_ac131_the_sync_only_reads(): void
    {
        $this->bitrixModule();
        $this->fakeBitrix(['101' => []]);

        $this->artisan('modules:sync');

        $this->assertNotEmpty(Http::recorded());
        foreach (Http::recorded() as [$request]) {
            $this->assertSame('GET', $request->method());
            $this->assertStringStartsWith(self::FAKE_WEBHOOK.'/', $request->url());
            $this->assertStringNotContainsString('//', parse_url($request->url(), PHP_URL_PATH));
        }
    }

    public function test_scheduled_sync_follows_the_module_interval(): void
    {
        $quarterHour = $this->bitrixModule();
        $hourly = $this->bitrixModule(interval: '1h');
        $this->fakeBitrix(['101' => []]);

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
        $this->bitrixModule(['status' => 'inactive']);
        $this->bitrixModule(['connection_status' => 'disconnected']);
        $this->bitrixModule(['connection_config' => ['endpoint' => 'https://erp.example.test/api']]);
        $this->bitrixModule(['connection_config' => ['endpoint' => 'http://crm.example.test/rest/999/fake-token']]);
        $this->fakeBitrix(['101' => []]);

        $this->artisan('modules:sync')->assertSuccessful();

        $this->assertDatabaseCount('module_records', 0);
        $this->assertDatabaseCount('module_sync_runs', 0);
    }

    private function lastRun(Module $module): ModuleSyncRun
    {
        return ModuleSyncRun::where('module_id', $module->module_id)->latest('sync_run_id')->firstOrFail();
    }
}
