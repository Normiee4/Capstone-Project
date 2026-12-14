<?php

namespace Tests\Feature\OrderTracking;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\ImportFailure;
use App\Models\OrderTracking\StageEvent;
use App\Modules\OrderTracking\Services\Bitrix24DealSource;
use App\Modules\OrderTracking\Services\DealImportService;
use App\Modules\OrderTracking\Services\DealSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Bitrix24DealSourceTest extends TestCase
{
    use RefreshDatabase;

    private const FAKE_WEBHOOK = 'https://crm.example.test/bitrix-fake/rest/999/fake-token';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config()->set('services.bitrix24.webhook_url', self::FAKE_WEBHOOK);
    }

    public function test_ac123_maps_company_before_contact_and_product_rows(): void
    {
        Http::fake([
            '*/crm.deal.get*' => Http::response([
                'result' => [
                    'ID' => 'deal-123',
                    'TITLE' => 'Deal #52837',
                    'COMPANY_ID' => 'company-77',
                    'CONTACT_ID' => 'contact-88',
                ],
            ]),
            '*/crm.deal.productrows.get*' => Http::response([
                'result' => [
                    ['PRODUCT_NAME' => 'Made-up Router', 'QUANTITY' => 2, 'PRICE' => '150.25'],
                ],
            ]),
        ]);

        $payload = app(Bitrix24DealSource::class)->fetchByBitrixDealId('deal-123');

        $this->assertSame([
            'bitrix_deal_id' => 'deal-123',
            'deal_number' => 'Deal #52837',
            'bitrix_client_ref' => 'company-77',
            'stage_name' => 'Deal won',
            'client_exists' => true,
            'items' => [
                ['product_name' => 'Made-up Router', 'quantity' => 2, 'unit_price' => '150.25'],
            ],
        ], $payload);
    }

    public function test_ac124_maps_contact_when_company_is_missing(): void
    {
        Http::fake([
            '*/crm.deal.get*' => Http::response([
                'result' => [
                    'ID' => 'deal-124',
                    'TITLE' => 'Lead #1999',
                    'COMPANY_ID' => null,
                    'CONTACT_ID' => 'contact-124',
                ],
            ]),
            '*/crm.deal.productrows.get*' => Http::response([
                'result' => [
                    ['PRODUCT_NAME' => 'Made-up Service', 'QUANTITY' => 1, 'PRICE' => '250.00'],
                ],
            ]),
        ]);

        $payload = app(Bitrix24DealSource::class)->fetchByBitrixDealId('deal-124');

        $this->assertSame('contact-124', $payload['bitrix_client_ref']);
        $this->assertTrue($payload['client_exists']);
    }

    public function test_ac125_has_no_selected_client_when_both_references_are_missing(): void
    {
        Http::fake([
            '*/crm.deal.get*' => Http::response([
                'result' => [
                    'ID' => 'deal-125',
                    'TITLE' => 'Deal #NoClient',
                    'COMPANY_ID' => null,
                    'CONTACT_ID' => null,
                ],
            ]),
            '*/crm.deal.productrows.get*' => Http::response([
                'result' => [
                    ['PRODUCT_NAME' => 'Made-up Item', 'QUANTITY' => 1, 'PRICE' => '100.00'],
                ],
            ]),
        ]);

        $payload = app(Bitrix24DealSource::class)->fetchByBitrixDealId('deal-125');

        $this->assertSame('', $payload['bitrix_client_ref']);
        $this->assertFalse($payload['client_exists']);
    }

    public function test_ac129_webhook_url_is_only_configured_through_environment(): void
    {
        $this->assertSame(self::FAKE_WEBHOOK, config('services.bitrix24.webhook_url'));

        foreach ([
            base_path('app'),
            base_path('routes'),
            base_path('config'),
            storage_path('logs'),
        ] as $directory) {
            if (!is_dir($directory)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory));
            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }

                $contents = @file_get_contents($file->getPathname());
                $this->assertStringNotContainsString(self::FAKE_WEBHOOK, (string) $contents);
            }
        }
    }

    public function test_ac130_no_real_bitrix_url_or_made_up_data_is_sent(): void
    {
        Http::fake([
            '*/crm.deal.get*' => Http::response([
                'result' => [
                    'ID' => 'fake-deal-130',
                    'TITLE' => 'Fake Deal',
                    'COMPANY_ID' => 'fake-company',
                    'CONTACT_ID' => 'fake-contact',
                ],
            ]),
            '*/crm.deal.productrows.get*' => Http::response([
                'result' => [
                    ['PRODUCT_NAME' => 'Fake Product', 'QUANTITY' => 1, 'PRICE' => '1.00'],
                ],
            ]),
        ]);

        $payload = app(Bitrix24DealSource::class)->fetchByBitrixDealId('fake-deal-130');

        $this->assertSame('fake-company', $payload['bitrix_client_ref']);
        Http::assertSent(fn ($request) => str_starts_with($request->url(), self::FAKE_WEBHOOK));
        Http::assertSentCount(2);
    }

    public function test_webhook_trailing_slash_does_not_create_double_slash(): void
    {
        config()->set('services.bitrix24.webhook_url', self::FAKE_WEBHOOK.'/');

        Http::fake([
            '*/crm.deal.get*' => Http::response(['result' => [
                'ID' => 'deal-slash',
                'TITLE' => 'Deal With Slash',
                'COMPANY_ID' => 'company-slash',
                'CONTACT_ID' => null,
            ]]),
            '*/crm.deal.productrows.get*' => Http::response(['result' => [
                ['PRODUCT_NAME' => 'Fake Item', 'QUANTITY' => 1, 'PRICE' => '100.00'],
            ]]),
        ]);

        app(Bitrix24DealSource::class)->fetchByBitrixDealId('deal-slash');

        foreach (Http::recorded() as [$request]) {
            $this->assertStringNotContainsString('//crm.', parse_url($request->url(), PHP_URL_PATH) ?? '');
            $this->assertStringStartsWith(rtrim(self::FAKE_WEBHOOK, '/').'/', $request->url());
        }
    }

    public function test_deal_read_requests_use_lowercase_id_parameter(): void
    {
        Http::fake([
            '*/crm.deal.get*' => Http::response(['result' => [
                'ID' => 'deal-lower-id',
                'TITLE' => 'Deal With Lowercase ID',
                'COMPANY_ID' => 'company-lower-id',
                'CONTACT_ID' => null,
            ]]),
            '*/crm.deal.productrows.get*' => Http::response(['result' => [
                ['PRODUCT_NAME' => 'Fake Item', 'QUANTITY' => 1, 'PRICE' => '100.00'],
            ]]),
        ]);

        app(Bitrix24DealSource::class)->fetchByBitrixDealId('deal-lower-id');

        Http::assertSent(function ($request) {
            if (!str_contains($request->url(), 'crm.deal.get')) {
                return false;
            }

            return ($request->data()['id'] ?? null) === 'deal-lower-id'
                && !array_key_exists('ID', $request->data());
        });
        Http::assertSent(function ($request) {
            if (!str_contains($request->url(), 'crm.deal.productrows.get')) {
                return false;
            }

            return ($request->data()['id'] ?? null) === 'deal-lower-id'
                && !array_key_exists('ID', $request->data());
        });
    }

    public function test_ac126_accepts_zero_price_only_when_complete_deal_total_is_above_zero(): void
    {
        $payload = [
            'bitrix_deal_id' => 'deal-126',
            'deal_number' => 'Deal #126',
            'bitrix_client_ref' => 'fake-company',
            'stage_name' => 'Deal won',
            'client_exists' => true,
            'items' => [
                ['product_name' => 'Free Bundle Item', 'quantity' => 1, 'unit_price' => '0.00'],
                ['product_name' => 'Paid Bundle Item', 'quantity' => 1, 'unit_price' => '100.00'],
            ],
        ];

        $result = app(DealImportService::class)->import($payload);

        $this->assertInstanceOf(Deal::class, $result);
        $this->assertDatabaseHas('deal_items', [
            'deal_id' => $result->deal_id,
            'product_name' => 'Free Bundle Item',
            'unit_price' => '0.00',
        ]);
    }

    public function test_ac127_rejects_only_zero_or_negative_prices(): void
    {
        $payload = [
            'bitrix_deal_id' => 'deal-127',
            'deal_number' => 'Deal #127',
            'bitrix_client_ref' => 'fake-company',
            'stage_name' => 'Deal won',
            'client_exists' => true,
            'items' => [
                ['product_name' => 'Fake Zero Item', 'quantity' => 1, 'unit_price' => '0.00'],
                ['product_name' => 'Fake Negative Item', 'quantity' => 1, 'unit_price' => '-1.00'],
            ],
        ];

        $result = app(DealImportService::class)->import($payload);

        $this->assertInstanceOf(ImportFailure::class, $result);
        $this->assertSame('ItemLines', $result->failed_check);
        $this->assertSame(0, Deal::count());
    }

    public function test_ac128_manual_retry_reads_latest_data_through_the_same_http_reader(): void
    {
        $failure = app(DealImportService::class)->import([
            'bitrix_deal_id' => 'deal-128',
            'deal_number' => 'Deal #128',
            'bitrix_client_ref' => 'fake-company',
            'stage_name' => 'In Progress',
            'client_exists' => true,
            'items' => [
                ['product_name' => 'Old Fake Item', 'quantity' => 1, 'unit_price' => '100.00'],
            ],
        ]);
        $this->assertInstanceOf(ImportFailure::class, $failure);

        Http::fake([
            '*/crm.deal.get*' => Http::response([
                'result' => [
                    'ID' => 'deal-128',
                    'TITLE' => 'Deal #128 Updated',
                    'COMPANY_ID' => 'fake-company',
                    'CONTACT_ID' => null,
                ],
            ]),
            '*/crm.deal.productrows.get*' => Http::response([
                'result' => [
                    ['PRODUCT_NAME' => 'Latest Fake Item', 'QUANTITY' => 2, 'PRICE' => '125.00'],
                ],
            ]),
        ]);
        $this->app->instance(DealSource::class, app(Bitrix24DealSource::class));

        $result = app(DealImportService::class)->retry($failure);

        $this->assertInstanceOf(Deal::class, $result);
        $this->assertSame('Deal #128 Updated', $result->deal_number);
        $this->assertDatabaseHas('deal_items', [
            'deal_id' => $result->deal_id,
            'product_name' => 'Latest Fake Item',
        ]);
    }

    public function test_ac131_inbound_read_makes_no_write_back_request_or_event(): void
    {
        Http::fake([
            '*/crm.deal.get*' => Http::response([
                'result' => [
                    'ID' => 'deal-131',
                    'TITLE' => 'Deal #131',
                    'COMPANY_ID' => 'fake-company',
                    'CONTACT_ID' => null,
                ],
            ]),
            '*/crm.deal.productrows.get*' => Http::response([
                'result' => [
                    ['PRODUCT_NAME' => 'Fake Item', 'QUANTITY' => 1, 'PRICE' => '100.00'],
                ],
            ]),
        ]);

        app(Bitrix24DealSource::class)->fetchByBitrixDealId('deal-131');

        foreach (Http::recorded() as [$request]) {
            $this->assertSame('GET', $request->method());
        }
        $this->assertSame(0, StageEvent::where('event_type', 'bitrix.write_back')->count());
    }
}
