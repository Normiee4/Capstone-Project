<?php

namespace Tests\Unit\OrderTracking;

use App\Modules\OrderTracking\Chain\ItemLines;
use App\Modules\OrderTracking\Chain\CheckFailure;
use PHPUnit\Framework\TestCase;

class ItemLinesHandlerTest extends TestCase
{
    public function test_it_passes_when_quantities_and_prices_are_above_zero(): void
    {
        $handler = new ItemLines();

        $this->assertNull($handler->handle([
            'items' => [
                ['product_name' => 'Router', 'quantity' => 2, 'unit_price' => 150.25],
            ],
        ]));
    }

    public function test_it_maps_to_ac04_and_fails_when_an_item_quantity_is_zero(): void
    {
        $handler = new ItemLines();

        $failure = $handler->handle([
            'items' => [
                ['product_name' => 'Router', 'quantity' => 0, 'unit_price' => 150.25],
            ],
        ]);

        $this->assertInstanceOf(CheckFailure::class, $failure);
        $this->assertSame('ItemLines', $failure->checkName);
        $this->assertSame('Item quantity and price must be above zero.', $failure->reason);
    }

    public function test_it_fails_when_an_item_price_is_zero_or_negative(): void
    {
        $handler = new ItemLines();

        $this->assertNotNull($handler->handle([
            'items' => [
                ['product_name' => 'Router', 'quantity' => 2, 'unit_price' => 0],
            ],
        ]));
    }

    public function test_it_rejects_price_aliases_without_the_canonical_key(): void
    {
        $handler = new ItemLines();
        $failures = [];

        foreach (['selling_price', 'price'] as $alias) {
            $failure = $handler->handle([
                'items' => [
                    ['product_name' => 'Router', 'quantity' => 2, $alias => 150.25],
                ],
            ]);

            $failures[$alias] = $failure instanceof CheckFailure
                ? [$failure->checkName, $failure->reason]
                : null;
        }

        $this->assertSame(array_fill_keys(
            ['selling_price', 'price'],
            ['ItemLines', 'Item quantity and price must be above zero.'],
        ), $failures);
    }

    public function test_it_rejects_missing_or_blank_product_names(): void
    {
        $handler = new ItemLines();
        $reason = 'Each item must have a product name, quantity, and price above zero.';
        $items = [
            'missing' => ['quantity' => 2, 'unit_price' => 150.25],
            'blank' => ['product_name' => " \t\n ", 'quantity' => 2, 'unit_price' => 150.25],
        ];
        $failures = [];

        foreach ($items as $case => $item) {
            $failure = $handler->handle(['items' => [$item]]);

            $failures[$case] = $failure instanceof CheckFailure
                ? [$failure->checkName, $failure->reason]
                : null;
        }

        $this->assertSame([
            'missing' => ['ItemLines', $reason],
            'blank' => ['ItemLines', $reason],
        ], $failures);
    }
}
