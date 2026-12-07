<?php

namespace Tests\Unit\OrderTracking;

use App\Modules\OrderTracking\Chain\CheckFailure;
use App\Modules\OrderTracking\Chain\TotalComputation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TotalComputationHandlerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_passes_the_accounting_sample_invoice_totals(): void
    {
        $handler = new TotalComputation();

        foreach ([
            ['inclusive', 'products', false, '112.00', '12.00', '1.00', '111.00'],
            ['inclusive', 'services', false, '112.00', '12.00', '2.00', '110.00'],
            ['zero-rated', 'products', false, '1000.00', '0.00', '10.00', '990.00'],
            ['inclusive', 'products', true, '112.00', '12.00', '6.00', '106.00'],
        ] as [$vatType, $saleCategory, $isGovernment, $gross, $vat, $withholding, $total]) {
            $failure = $handler->handle($this->payload(
                $vatType,
                $saleCategory,
                $isGovernment,
                $gross,
                $vat,
                $withholding,
                $total,
            ));

            $this->assertNull($failure);
        }
    }

    public function test_it_rounds_computed_amounts_half_up_to_two_decimal_places(): void
    {
        $failure = (new TotalComputation())->handle($this->payload(
            'inclusive',
            'products',
            false,
            '0.14',
            '0.02',
            '0.00',
            '0.14',
        ));

        $this->assertNull($failure);
    }

    public function test_it_fails_when_any_supplied_amount_does_not_match_the_recomputed_amount(): void
    {
        $handler = new TotalComputation();
        $mismatchedAmounts = [
            'subtotal' => '113.00',
            'vat_amount' => '11.00',
            'withholding_amount' => '2.00',
            'total' => '110.00',
        ];

        foreach ($mismatchedAmounts as $key => $value) {
            $payload = $this->payload(
                'inclusive',
                'products',
                false,
                '112.00',
                '12.00',
                '1.00',
                '111.00',
            );
            $payload[$key] = $value;
            $failure = $handler->handle($payload);

            $this->assertInstanceOf(CheckFailure::class, $failure);
            $this->assertSame('TotalComputation', $failure->checkName);
        }
    }

    public function test_it_fails_when_any_supplied_amount_is_missing(): void
    {
        $handler = new TotalComputation();

        foreach (['subtotal', 'vat_amount', 'withholding_amount', 'total'] as $key) {
            $payload = $this->payload(
                'inclusive',
                'products',
                false,
                '112.00',
                '12.00',
                '1.00',
                '111.00',
            );
            unset($payload[$key]);
            $failure = $handler->handle($payload);

            $this->assertInstanceOf(CheckFailure::class, $failure);
            $this->assertSame('TotalComputation', $failure->checkName);
        }
    }

    public function test_it_fails_when_any_supplied_amount_is_not_a_non_negative_decimal_string(): void
    {
        $handler = new TotalComputation();

        foreach (['subtotal', 'vat_amount', 'withholding_amount', 'total'] as $key) {
            foreach ([null, 'not-an-amount', '-1.00', 112.00] as $invalidAmount) {
                $payload = $this->payload(
                    'inclusive',
                    'products',
                    false,
                    '112.00',
                    '12.00',
                    '1.00',
                    '111.00',
                );
                $payload[$key] = $invalidAmount;
                $failure = $handler->handle($payload);

                $this->assertInstanceOf(CheckFailure::class, $failure);
                $this->assertSame('TotalComputation', $failure->checkName);
            }
        }
    }

    private function payload(
        string $vatType,
        string $saleCategory,
        bool $isGovernment,
        string $gross,
        string $vat,
        string $withholding,
        string $total,
    ): array {
        $vatTypeId = DB::table('vat_types')->where('name', $vatType)->value('id');
        $this->assertNotNull($vatTypeId, "Missing isolated lookup row for {$vatType}.");

        return [
            'items' => [[
                'product_name' => 'Sample item',
                'quantity' => 1,
                'unit_price' => $gross,
            ]],
            'sale_category' => $saleCategory,
            'is_government' => $isGovernment,
            'vat_type_id' => (int) $vatTypeId,
            'subtotal' => $gross,
            'vat_amount' => $vat,
            'withholding_amount' => $withholding,
            'total' => $total,
        ];
    }
}
