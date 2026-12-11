<?php

namespace Tests\Unit\OrderTracking;

use App\Modules\OrderTracking\Chain\RequiredFields;
use App\Modules\OrderTracking\Chain\CheckFailure;
use PHPUnit\Framework\TestCase;

class RequiredFieldsHandlerTest extends TestCase
{
    public function test_it_passes_when_required_fields_are_present(): void
    {
        $handler = new RequiredFields();

        $this->assertNull($handler->handle([
            'deal_number' => 'Deal #52837',
            'bitrix_client_ref' => 'CLIENT-100',
            'items' => [['product_name' => 'Router', 'quantity' => 1, 'unit_price' => 100]],
        ]));
    }

    public function test_it_maps_to_ac01_and_fails_when_the_deal_number_is_missing(): void
    {
        $handler = new RequiredFields();

        $failure = $handler->handle([
            'deal_number' => '',
            'bitrix_client_ref' => 'CLIENT-100',
            'items' => [['product_name' => 'Router', 'quantity' => 1, 'unit_price' => 100]],
        ]);

        $this->assertInstanceOf(CheckFailure::class, $failure);
        $this->assertSame('RequiredFields', $failure->checkName);
        $this->assertSame('Deal number, client reference, and items are required.', $failure->reason);
    }

    public function test_it_rejects_a_deal_number_made_only_of_invisible_characters(): void
    {
        $handler = new RequiredFields();

        $failure = $handler->handle([
            'deal_number' => "\u{200B}\u{2060}\u{FEFF}",
            'bitrix_client_ref' => 'CLIENT-100',
            'items' => [['product_name' => 'Router', 'quantity' => 1, 'unit_price' => 100]],
        ]);

        $this->assertInstanceOf(CheckFailure::class, $failure);
        $this->assertSame('RequiredFields', $failure->checkName);
        $this->assertSame('Deal number, client reference, and items are required.', $failure->reason);
    }

    public function test_it_rejects_client_reference_aliases_without_the_canonical_key(): void
    {
        $handler = new RequiredFields();
        $failures = [];

        foreach (['client_reference', 'clientReference', 'client_id'] as $alias) {
            $failure = $handler->handle([
                'deal_number' => 'Deal #52837',
                $alias => 'CLIENT-100',
                'items' => [['product_name' => 'Router', 'quantity' => 1, 'unit_price' => 100]],
            ]);

            $failures[$alias] = $failure instanceof CheckFailure
                ? [$failure->checkName, $failure->reason]
                : null;
        }

        $this->assertSame(array_fill_keys(
            ['client_reference', 'clientReference', 'client_id'],
            ['RequiredFields', 'Deal number, client reference, and items are required.'],
        ), $failures);
    }
}
