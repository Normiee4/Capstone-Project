<?php

namespace Tests\Unit\OrderTracking;

use App\Modules\OrderTracking\Chain\CheckFailure;
use App\Modules\OrderTracking\Chain\Withholding2307;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Withholding2307HandlerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_accepts_the_defined_vat_inclusive_and_zero_rated_profiles(): void
    {
        $handler = new Withholding2307();

        foreach ([
            ['inclusive', 'products', false, '112.00', '12.00', '1.00', '111.00'],
            ['inclusive', 'services', false, '112.00', '12.00', '2.00', '110.00'],
            ['zero-rated', 'products', false, '1000.00', '0.00', '10.00', '990.00'],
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

    public function test_it_fails_when_sale_category_or_government_flag_is_missing_or_invalid(): void
    {
        $handler = new Withholding2307();
        $validPayload = $this->payload(
            'inclusive',
            'products',
            false,
            '112.00',
            '12.00',
            '1.00',
            '111.00',
        );

        $invalidPayloads = [];

        $missingCategory = $validPayload;
        unset($missingCategory['sale_category']);
        $invalidPayloads[] = $missingCategory;

        foreach ([null, '', 'product', 1] as $saleCategory) {
            $payload = $validPayload;
            $payload['sale_category'] = $saleCategory;
            $invalidPayloads[] = $payload;
        }

        $missingGovernmentFlag = $validPayload;
        unset($missingGovernmentFlag['is_government']);
        $invalidPayloads[] = $missingGovernmentFlag;

        foreach ([null, 0, 1, 'false'] as $isGovernment) {
            $payload = $validPayload;
            $payload['is_government'] = $isGovernment;
            $invalidPayloads[] = $payload;
        }

        foreach ($invalidPayloads as $payload) {
            $failure = $handler->handle($payload);

            $this->assertInstanceOf(CheckFailure::class, $failure);
            $this->assertSame('Withholding2307', $failure->checkName);
        }
    }

    public function test_it_does_not_accept_aliases_in_place_of_canonical_keys(): void
    {
        $handler = new Withholding2307();
        $validPayload = $this->payload(
            'inclusive',
            'products',
            false,
            '112.00',
            '12.00',
            '1.00',
            '111.00',
        );

        $aliasPayloads = [];

        $categoryAlias = $validPayload;
        unset($categoryAlias['sale_category']);
        $categoryAlias['category'] = 'products';
        $aliasPayloads[] = $categoryAlias;

        $governmentAlias = $validPayload;
        unset($governmentAlias['is_government']);
        $governmentAlias['government'] = false;
        $aliasPayloads[] = $governmentAlias;

        foreach ($aliasPayloads as $payload) {
            $failure = $handler->handle($payload);

            $this->assertInstanceOf(CheckFailure::class, $failure);
            $this->assertSame('Withholding2307', $failure->checkName);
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
            'bitrix_client_ref' => 'SAMPLE-CLIENT',
            'items' => [[
                'product_name' => 'Sample item',
                'quantity' => 1,
                'unit_price' => $gross,
            ]],
            'sale_category' => $saleCategory,
            'is_government' => $isGovernment,
            'unpaid_balance_result' => false,
            'payment_mode_id' => 1,
            'payment_term_id' => null,
            'vat_type_id' => (int) $vatTypeId,
            'subtotal' => $gross,
            'vat_amount' => $vat,
            'withholding_amount' => $withholding,
            'total' => $total,
        ];
    }
}
