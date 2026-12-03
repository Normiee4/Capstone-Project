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
}
