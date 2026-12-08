<?php

namespace Tests\Unit\OrderTracking;

use App\Modules\OrderTracking\Chain\CheckFailure;
use App\Modules\OrderTracking\Chain\Government;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GovernmentHandlerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_fails_when_sale_category_or_government_flag_is_missing_or_invalid(): void
    {
        $handler = new Government();
        $vatTypeId = DB::table('vat_types')->where('name', 'inclusive')->value('id');
        $this->assertNotNull($vatTypeId);

        $validPayload = [
            'sale_category' => 'products',
            'is_government' => true,
            'vat_type_id' => (int) $vatTypeId,
        ];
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

        foreach ([null, 0, 1, 'true'] as $isGovernment) {
            $payload = $validPayload;
            $payload['is_government'] = $isGovernment;
            $invalidPayloads[] = $payload;
        }

        foreach ($invalidPayloads as $payload) {
            $failure = $handler->handle($payload);

            $this->assertInstanceOf(CheckFailure::class, $failure);
            $this->assertSame('Government', $failure->checkName);
        }
    }
}
