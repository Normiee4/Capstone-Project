<?php

namespace Tests\Unit\OrderTracking;

use App\Modules\OrderTracking\Chain\CheckFailure;
use App\Modules\OrderTracking\Chain\DealDetails;
use PHPUnit\Framework\TestCase;

class DealDetailsHandlerTest extends TestCase
{
    public function test_it_passes_when_client_and_item_details_are_complete(): void
    {
        $handler = new DealDetails();

        $this->assertNull($handler->handle([
            'bitrix_client_ref' => 'CLIENT-100',
            'items' => [
                [
                    'product_name' => 'Router',
                    'quantity' => 2,
                    'unit_price' => '150.25',
                ],
            ],
        ]));
    }

    public function test_it_fails_when_the_client_reference_is_missing_or_invalid(): void
    {
        $handler = new DealDetails();
        $validPayload = [
            'bitrix_client_ref' => 'CLIENT-100',
            'items' => [[
                'product_name' => 'Router',
                'quantity' => 1,
                'unit_price' => '10.00',
            ]],
        ];

        $invalidPayloads = [];
        $missing = $validPayload;
        unset($missing['bitrix_client_ref']);
        $invalidPayloads[] = $missing;

        foreach ([null, '', '   ', 100] as $invalidReference) {
            $payload = $validPayload;
            $payload['bitrix_client_ref'] = $invalidReference;
            $invalidPayloads[] = $payload;
        }

        $aliasPayload = $validPayload;
        unset($aliasPayload['bitrix_client_ref']);
        $aliasPayload['client_reference'] = 'CLIENT-100';
        $invalidPayloads[] = $aliasPayload;

        foreach ($invalidPayloads as $payload) {
            $this->assertFailure($handler->handle($payload));
        }
    }

    public function test_it_fails_when_items_are_missing_invalid_or_empty(): void
    {
        $handler = new DealDetails();
        $validPayload = ['bitrix_client_ref' => 'CLIENT-100'];

        $invalidPayloads = [];
        $missing = $validPayload;
        $invalidPayloads[] = $missing;

        foreach ([null, 'not-an-array', []] as $items) {
            $payload = $validPayload;
            $payload['items'] = $items;
            $invalidPayloads[] = $payload;
        }

        foreach ($invalidPayloads as $payload) {
            $this->assertFailure($handler->handle($payload));
        }
    }

    public function test_it_fails_when_an_item_has_missing_or_invalid_fields(): void
    {
        $handler = new DealDetails();
        $validItem = [
            'product_name' => 'Router',
            'quantity' => 1,
            'unit_price' => '10.00',
        ];
        $invalidItems = [];

        foreach (['product_name', 'quantity', 'unit_price'] as $requiredKey) {
            $item = $validItem;
            unset($item[$requiredKey]);
            $invalidItems[] = $item;
        }

        foreach ([
            ['product_name' => '', 'quantity' => 1, 'unit_price' => '10.00'],
            ['product_name' => 42, 'quantity' => 1, 'unit_price' => '10.00'],
            ['product_name' => 'Router', 'quantity' => '1', 'unit_price' => '10.00'],
            ['product_name' => 'Router', 'quantity' => 0, 'unit_price' => '10.00'],
            ['product_name' => 'Router', 'quantity' => -1, 'unit_price' => '10.00'],
            ['product_name' => 'Router', 'quantity' => 1, 'unit_price' => '0.00'],
            ['product_name' => 'Router', 'quantity' => 1, 'unit_price' => '-1.00'],
            ['product_name' => 'Router', 'quantity' => 1, 'unit_price' => 10.00],
            ['product_name' => 'Router', 'quantity' => 1, 'price' => '10.00'],
            ['product_name' => 'Router', 'quantity' => 1, 'unit_price' => '10.00', 'price' => '10.00'],
            'not-an-item-object',
        ] as $invalidItem) {
            $invalidItems[] = $invalidItem;
        }

        foreach ($invalidItems as $item) {
            $this->assertFailure($handler->handle([
                'bitrix_client_ref' => 'CLIENT-100',
                'items' => [$item],
            ]));
        }
    }

    public function test_it_accepts_a_free_item_when_another_item_is_priced(): void
    {
        $this->assertNull((new DealDetails())->handle([
            'bitrix_client_ref' => 'CLIENT-100',
            'items' => [
                ['product_name' => 'Router', 'quantity' => 1, 'unit_price' => '10.00'],
                ['product_name' => 'Cable', 'quantity' => 2, 'unit_price' => '0.00'],
            ],
        ]));
    }

    private function assertFailure(?CheckFailure $failure): void
    {
        $this->assertInstanceOf(CheckFailure::class, $failure);
        $this->assertSame('DealDetails', $failure->checkName);
    }
}
