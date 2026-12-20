<?php

namespace Tests\Feature\ModuleRegistry;

use App\Models\Module;
use App\Modules\ModuleRegistry\Services\DealModuleService;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** Made-up Bitrix24 data only. No test may reach a real account. */
trait FakesBitrix24
{
    private const FAKE_WEBHOOK = 'https://crm.example.test/rest/999/fake-token';

    private function setUpBitrix24(): void
    {
        config()->set('services.bitrix24.import_from', '2026-12-14T09:00:00+08:00');
        config()->set('services.bitrix24.overlap_minutes', 5);
        Http::preventStrayRequests();
    }

    /**
     * @param  array<string, array<string, mixed>>  $deals  Bitrix24 deal values by deal id
     * @param  array<string, mixed>  $overrides  fake responses that replace the normal ones
     */
    private function fakeBitrix(array $deals, array $overrides = []): void
    {
        $deals = array_map(
            fn (array $deal, string|int $id) => $deal + [
                'ID' => (string) $id,
                'TITLE' => "Deal #{$id}",
                'COMPANY_ID' => '7',
                'CONTACT_ID' => '8',
                'ASSIGNED_BY_ID' => '9',
                'WON_AT' => '2026-12-14T10:00:00+08:00',
                'ROWS' => [
                    ['PRODUCT_NAME' => 'Router', 'QUANTITY' => 2, 'PRICE' => '150.25'],
                    ['PRODUCT_NAME' => 'Cable', 'QUANTITY' => 3, 'PRICE' => '10.00'],
                ],
            ],
            $deals,
            array_keys($deals),
        );
        $byId = array_column($deals, null, 'ID');

        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($overrides + [
            '*/crm.stagehistory.list*' => Http::response(['result' => ['items' => array_map(
                static fn (array $deal) => ['ID' => '9'.$deal['ID'], 'OWNER_ID' => $deal['ID'], 'CREATED_TIME' => $deal['WON_AT'], 'STAGE_ID' => 'WON'],
                $deals,
            )]]),
            '*/crm.deal.fields*' => Http::response(['result' => [
                'UF_OLD' => ['type' => 'string', 'listLabel' => 'Supplier Name'],
                'UF_NEW' => ['type' => 'string', 'listLabel' => 'Supplier Name '],
                'UF_TERMS' => ['type' => 'enumeration', 'listLabel' => 'Payment Terms', 'items' => [['ID' => '45', 'VALUE' => 'COD']]],
                'UF_FILE' => ['type' => 'file', 'listLabel' => 'Company PO'],
            ]]),
            '*/crm.deal.list*' => fn (Request $request) => Http::response(['result' => array_values(array_map(
                static fn (array $deal) => array_diff_key($deal, ['WON_AT' => 1, 'ROWS' => 1]),
                array_intersect_key($byId, array_flip($request->data()['filter']['@ID'])),
            ))]),
            '*/crm.deal.productrows.get*' => fn (Request $request) => Http::response(['result' => $byId[$request->data()['id']]['ROWS']]),
            '*/user.get*' => Http::response(['result' => [['ID' => '9', 'NAME' => 'Alex', 'LAST_NAME' => 'Agent']]]),
            '*/crm.company.list*' => Http::response(['result' => [
                ['ID' => '7', 'TITLE' => 'Sample Corp', 'EMAIL' => [['VALUE' => 'buyer@sample.test']]],
            ]]),
            '*/crm.contact.list*' => Http::response(['result' => [
                ['ID' => '8', 'NAME' => 'Sam', 'LAST_NAME' => 'Sample', 'PHONE' => [['VALUE' => '000-111']]],
            ]]),
            '*/crm.requisite.list*' => Http::response(['result' => [['ID' => '70', 'ENTITY_ID' => '7']]]),
            '*/crm.address.list*' => Http::response(['result' => [['ENTITY_ID' => '70', 'ADDRESS_1' => '1 Test St', 'CITY' => 'Manila']]]),
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function bitrixModule(array $attributes = [], string $interval = '15m'): Module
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

    /** A module whose records become Order Tracking deals, with the fields the registry adds. */
    private function dealsModule(array $attributes = []): Module
    {
        $module = $this->bitrixModule($attributes + ['creates_deals' => true]);
        app(DealModuleService::class)->prepare($module);

        return $module->fresh();
    }
}
