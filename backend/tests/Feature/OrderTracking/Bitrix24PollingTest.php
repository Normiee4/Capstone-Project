<?php

namespace Tests\Feature\OrderTracking;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\StageEvent;
use App\Modules\OrderTracking\Services\Bitrix24PollingService;
use App\Modules\OrderTracking\Services\DealSource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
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
        config()->set('services.bitrix24.webhook_url', self::FAKE_WEBHOOK);
        config()->set('services.bitrix24.import_from', '2026-12-14T09:00:00+08:00');
        config()->set('services.bitrix24.overlap_minutes', 5);
    }

    public function test_ac119_poll_is_due_and_reads_all_history_pages(): void
    {
        $stageHistory = Http::sequence()
            ->push([
                'result' => [
                    'items' => [
                        [
                            'ID' => 900001,
                            'OWNER_ID' => 551001,
                            'CREATED_TIME' => '2026-12-14T10:00:00+08:00',
                            'STAGE_ID' => 'WON',
                        ],
                    ],
                ],
                'next' => 50,
                'total' => 120,
            ])
            ->push([
                'result' => [
                    'items' => [
                        [
                            'ID' => 900002,
                            'OWNER_ID' => 551002,
                            'CREATED_TIME' => '2026-12-14T10:01:00+08:00',
                            'STAGE_ID' => 'WON',
                        ],
                    ],
                ],
                'next' => 100,
                'total' => 120,
            ])
            ->push([
                'result' => [
                    'items' => [],
                ],
                'total' => 120,
            ]);

        Http::fake([
            '*/crm.stagehistory.list*' => $stageHistory,
            '*/crm.deal.get*' => Http::response(['result' => [
                'ID' => 551001,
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
            && $request->data()['filter']['STAGE_ID'] === 'WON'
            && isset($request->data()['filter']['>=CREATED_TIME'])
            && !array_key_exists('count', $request->data())
            && !array_key_exists('PAGE_SIZE', $request->data()));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'crm.stagehistory.list')
            && ($request->data()['start'] ?? 0) === 50);
        $this->assertGreaterThanOrEqual(3, collect(Http::recorded())->count());
    }

    public function test_ac120_ignores_won_deal_older_than_import_from(): void
    {
        Http::fake([
            '*/crm.stagehistory.list*' => Http::response([
                'result' => [
                    'items' => [
                            ['ID' => 900003, 'OWNER_ID' => 551003, 'CREATED_TIME' => '2026-12-14T08:59:59+08:00', 'STAGE_ID' => 'WON'],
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
                'result' => ['items' => [['ID' => 900004, 'OWNER_ID' => 551004, 'CREATED_TIME' => '2026-12-14T10:00:00+08:00', 'STAGE_ID' => 'WON']]],
            ]),
            '*/crm.deal.get*' => Http::response(['result' => [
                'ID' => 551004,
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
            'bitrix_deal_id' => '551004',
            'deal_number' => 'Fake Deal #121',
        ]);
    }

    public function test_ac122_duplicate_deal_is_silently_skipped(): void
    {
        Deal::create([
            'deal_number' => 'Existing Fake Deal',
            'bitrix_deal_id' => '551005',
            'bitrix_client_ref' => 'fake-company',
            'status' => 'active',
            'imported_at' => now(),
        ]);

        Http::fake([
            '*/crm.stagehistory.list*' => Http::response([
                'result' => ['items' => [
                    ['ID' => 900005, 'OWNER_ID' => 551005, 'CREATED_TIME' => '2026-12-14T10:00:00+08:00', 'STAGE_ID' => 'WON'],
                    ['ID' => 900006, 'OWNER_ID' => 551005, 'CREATED_TIME' => '2026-12-14T10:00:00+08:00', 'STAGE_ID' => 'WON'],
                ]],
            ]),
        ]);

        app(Bitrix24PollingService::class)->poll();

        $this->assertSame(1, Deal::where('bitrix_deal_id', '551005')->count());
        $this->assertSame(0, StageEvent::where('deal_id', null)->count());
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'crm.deal.get'));
    }

    public function test_ac132_failed_history_page_does_not_advance_last_successful_time(): void
    {
        Cache::put(self::LAST_SUCCESSFUL_KEY, '2026-12-14T10:00:00+08:00');

        Http::fake([
            '*/crm.stagehistory.list*' => Http::response(['result' => ['items' => [
                ['ID' => 900007, 'OWNER_ID' => 551007, 'CREATED_TIME' => '2026-12-14T10:01:00+08:00', 'STAGE_ID' => 'WON'],
            ]]], 500),
        ]);

        app(Bitrix24PollingService::class)->poll();

        $this->assertSame(
            '2026-12-14T10:00:00+08:00',
            Cache::get(self::LAST_SUCCESSFUL_KEY),
        );
    }

    public function test_ac132_failed_deal_read_after_history_success_does_not_advance_last_successful_time(): void
    {
        Cache::put(self::LAST_SUCCESSFUL_KEY, '2026-12-14T10:00:00+08:00');

        Http::fake([
            '*/crm.stagehistory.list*' => Http::response([
                'result' => ['items' => [
                    ['ID' => 900008, 'OWNER_ID' => 551008, 'CREATED_TIME' => '2026-12-14T10:01:00+08:00', 'STAGE_ID' => 'WON'],
                ]],
                'total' => 1,
            ]),
            '*/crm.deal.get*' => Http::response(['error' => 'fake deal read failure'], 500),
        ]);

        app(Bitrix24PollingService::class)->poll();

        $this->assertSame(
            '2026-12-14T10:00:00+08:00',
            Cache::get(self::LAST_SUCCESSFUL_KEY),
        );
        Http::assertSent(fn ($request) => str_contains($request->url(), 'crm.deal.get')
            && str_contains($request->url(), '551008'));
    }

    public function test_ac133_compares_timestamps_by_instant_across_offsets(): void
    {
        config()->set('services.bitrix24.import_from', '2026-12-14T09:00:00+08:00');
        Http::fake([
            '*/crm.stagehistory.list*' => Http::response([
                'result' => ['items' => [
                    ['ID' => 900009, 'OWNER_ID' => 551009, 'CREATED_TIME' => '2026-12-14T04:05:00+03:00', 'STAGE_ID' => 'WON'],
                ]],
            ]),
            '*/crm.deal.get*' => Http::response(['result' => [
                'ID' => 551009,
                'TITLE' => 'Fake Deal #133',
                'COMPANY_ID' => 'fake-company',
                'CONTACT_ID' => null,
            ]]),
            '*/crm.deal.productrows.get*' => Http::response(['result' => [
                ['PRODUCT_NAME' => 'Fake Item', 'QUANTITY' => 1, 'PRICE' => '100.00'],
            ]]),
        ]);

        app(Bitrix24PollingService::class)->poll();

        $this->assertDatabaseHas('deals', ['bitrix_deal_id' => '551009']);
    }

    public function test_successful_poll_saves_the_time_before_the_first_history_request(): void
    {
        CarbonImmutable::setTestNow('2026-12-14T11:23:45+08:00');

        Http::fake([
            '*/crm.stagehistory.list*' => Http::response([
                'result' => ['items' => []],
            ]),
        ]);

        app(Bitrix24PollingService::class)->poll();

        $this->assertTrue(
            CarbonImmutable::parse((string) Cache::get(self::LAST_SUCCESSFUL_KEY))
                ->equalTo(CarbonImmutable::parse('2026-12-14T11:23:45+08:00')),
        );

        CarbonImmutable::setTestNow();
    }

    public function test_failed_deal_read_logs_only_deal_id_and_exception_class(): void
    {
        Log::spy();

        Http::fake([
            '*/crm.stagehistory.list*' => Http::response([
                'result' => ['items' => [
                    ['ID' => 900010, 'OWNER_ID' => 551010, 'CREATED_TIME' => '2026-12-14T10:00:00+08:00', 'STAGE_ID' => 'WON'],
                ]],
            ]),
            '*/crm.deal.get*' => Http::response([
                'error' => 'secret fake deal read failure',
            ], 500),
        ]);

        app(Bitrix24PollingService::class)->poll();

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context) {
            return $message === 'Bitrix24 deal processing failed.'
                && $context === [
                    'deal_id' => '551010',
                    'exception' => RuntimeException::class,
                ];
        });
    }

    public function test_failed_deal_import_logs_only_deal_id_and_exception_class(): void
    {
        Log::spy();

        Http::fake([
            '*/crm.stagehistory.list*' => Http::response([
                'result' => ['items' => [
                    ['ID' => 900011, 'OWNER_ID' => 551011, 'CREATED_TIME' => '2026-12-14T10:00:00+08:00', 'STAGE_ID' => 'WON'],
                ]],
            ]),
        ]);

        $this->app->instance(DealSource::class, new class implements DealSource
        {
            public function fetchByBitrixDealId(string $bitrixDealId): array
            {
                throw new RuntimeException('secret exception message with https://secret.example/rest/token');
            }
        });

        app(Bitrix24PollingService::class)->poll();

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context) {
            return $message === 'Bitrix24 deal processing failed.'
                && $context === [
                    'deal_id' => '551011',
                    'exception' => RuntimeException::class,
                ];
        });
    }
}
