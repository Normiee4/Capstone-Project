<?php

namespace Tests\Feature\OrderTracking;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\StageEvent;
use App\Modules\OrderTracking\Services\Bitrix24PollingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Bitrix24PollingTest extends TestCase
{
    use RefreshDatabase;

    private const FAKE_WEBHOOK = 'https://crm.example.test/bitrix-fake/rest/999/fake-token';
    private const LAST_SUCCESSFUL_KEY = 'order-tracking:bitrix24:last-successful-poll-at';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake();
        config()->set('services.bitrix24.webhook_url', self::FAKE_WEBHOOK);
        config()->set('services.bitrix24.import_from', '2026-12-14T09:00:00+08:00');
        config()->set('services.bitrix24.overlap_minutes', 5);
        config()->set('services.bitrix24.page_size', 50);
    }

    public function test_ac119_poll_is_due_and_reads_all_history_pages(): void
    {
        $stageHistory = Http::sequence()
            ->push([
                'result' => [
                    'items' => [
                        ['ID' => 'fake-deal-119', 'CREATED_TIME' => '2026-12-14T10:00:00+08:00'],
                    ],
                    'next' => 50,
                ],
            ])
            ->push([
                'result' => [
                    'items' => [
                        ['ID' => 'fake-deal-119b', 'CREATED_TIME' => '2026-12-14T10:01:00+08:00'],
                    ],
                    'next' => 100,
                ],
            ])
            ->push([
                'result' => [
                    'items' => [],
                    'next' => null,
                ],
            ]);

        Http::fake([
            '*/crm.stagehistory.list*' => $stageHistory,
            '*/crm.deal.get*' => Http::response(['result' => [
                'ID' => 'fake-deal-119',
                'TITLE' => 'Fake Deal #119',
                'COMPANY_ID' => 'fake-company',
                'CONTACT_ID' => null,
            ]]),
            '*/crm.deal.productrows.get*' => Http::response(['result' => [
                ['PRODUCT_NAME' => 'Fake Item', 'QUANTITY' => 1, 'PRICE' => '100.00'],
            ]]),
        ]);

        app(Bitrix24PollingService::class)->poll();

        Http::assertSent(fn ($request) => str_contains($request->url(), 'crm.stagehistory.list')
            && $request->data()['entityTypeId'] === 2
            && $request->data()['STAGE_ID'] === 'WON'
            && ($request->data()['count'] ?? $request->data()['PAGE_SIZE'] ?? null) === 50);
        $this->assertGreaterThanOrEqual(3, collect(Http::recorded())->count());
    }

    public function test_ac120_ignores_won_deal_older_than_import_from(): void
    {
        Http::fake([
            '*/crm.stagehistory.list*' => Http::response([
                'result' => [
                    'items' => [
                        ['ID' => 'fake-deal-old', 'CREATED_TIME' => '2026-12-14T08:59:59+08:00'],
                    ],
                ],
            ]),
        ]);

        app(Bitrix24PollingService::class)->poll();

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'crm.deal.get'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'crm.deal.productrows.get'));
        $this->assertSame(0, Deal::count());
        $this->assertSame(0, StageEvent::count());
    }

    public function test_ac121_imports_discovered_deal_without_checking_current_stage(): void
    {
        Http::fake([
            '*/crm.stagehistory.list*' => Http::response([
                'result' => ['items' => [['ID' => 'fake-deal-121', 'CREATED_TIME' => '2026-12-14T10:00:00+08:00']]],
            ]),
            '*/crm.deal.get*' => Http::response(['result' => [
                'ID' => 'fake-deal-121',
                'TITLE' => 'Fake Deal #121',
                'COMPANY_ID' => 'fake-company',
                'CONTACT_ID' => null,
            ]]),
            '*/crm.deal.productrows.get*' => Http::response(['result' => [
                ['PRODUCT_NAME' => 'Fake Item', 'QUANTITY' => 1, 'PRICE' => '100.00'],
            ]]),
        ]);

        app(Bitrix24PollingService::class)->poll();

        $this->assertDatabaseHas('deals', [
            'bitrix_deal_id' => 'fake-deal-121',
            'deal_number' => 'Fake Deal #121',
        ]);
    }

    public function test_ac122_duplicate_deal_is_silently_skipped(): void
    {
        Deal::create([
            'deal_number' => 'Existing Fake Deal',
            'bitrix_deal_id' => 'fake-deal-122',
            'bitrix_client_ref' => 'fake-company',
            'status' => 'active',
            'imported_at' => now(),
        ]);

        Http::fake([
            '*/crm.stagehistory.list*' => Http::response([
                'result' => ['items' => [
                    ['ID' => 'fake-deal-122', 'CREATED_TIME' => '2026-12-14T10:00:00+08:00'],
                    ['ID' => 'fake-deal-122', 'CREATED_TIME' => '2026-12-14T10:00:00+08:00'],
                ]],
            ]),
        ]);

        app(Bitrix24PollingService::class)->poll();

        $this->assertSame(1, Deal::where('bitrix_deal_id', 'fake-deal-122')->count());
        $this->assertSame(0, StageEvent::where('deal_id', null)->count());
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'crm.deal.get'));
    }

    public function test_ac132_failed_page_or_read_does_not_advance_last_successful_time(): void
    {
        Cache::put(self::LAST_SUCCESSFUL_KEY, '2026-12-14T10:00:00+08:00');

        Http::fake([
            '*/crm.stagehistory.list*' => Http::response(['result' => ['items' => [
                ['ID' => 'fake-deal-132', 'CREATED_TIME' => '2026-12-14T10:01:00+08:00'],
            ]]], 500),
        ]);

        app(Bitrix24PollingService::class)->poll();

        $this->assertSame(
            '2026-12-14T10:00:00+08:00',
            Cache::get(self::LAST_SUCCESSFUL_KEY),
        );
    }

    public function test_ac133_compares_timestamps_by_instant_across_offsets(): void
    {
        config()->set('services.bitrix24.import_from', '2026-12-14T09:00:00+08:00');
        Http::fake([
            '*/crm.stagehistory.list*' => Http::response([
                'result' => ['items' => [
                    ['ID' => 'fake-deal-133', 'CREATED_TIME' => '2026-12-14T04:05:00+03:00'],
                ]],
            ]),
            '*/crm.deal.get*' => Http::response(['result' => [
                'ID' => 'fake-deal-133',
                'TITLE' => 'Fake Deal #133',
                'COMPANY_ID' => 'fake-company',
                'CONTACT_ID' => null,
            ]]),
            '*/crm.deal.productrows.get*' => Http::response(['result' => [
                ['PRODUCT_NAME' => 'Fake Item', 'QUANTITY' => 1, 'PRICE' => '100.00'],
            ]]),
        ]);

        app(Bitrix24PollingService::class)->poll();

        $this->assertDatabaseHas('deals', ['bitrix_deal_id' => 'fake-deal-133']);
    }
}
