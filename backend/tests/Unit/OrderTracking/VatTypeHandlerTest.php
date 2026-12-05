<?php

namespace Tests\Unit\OrderTracking;

use App\Modules\OrderTracking\Chain\CheckFailure;
use App\Modules\OrderTracking\Chain\VatType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VatTypeHandlerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_passes_for_each_supported_vat_type_id(): void
    {
        foreach (['inclusive', 'zero-rated', 'exempt'] as $name) {
            $vatTypeId = DB::table('vat_types')
                ->where('name', $name)
                ->value('id');

            $this->assertNotNull($vatTypeId, "Missing isolated lookup row for {$name}.");
            $this->assertNull((new VatType())->handle([
                'vat_type_id' => (int) $vatTypeId,
            ]));
        }
    }

    public function test_it_fails_for_an_unknown_vat_type_id(): void
    {
        $failure = (new VatType())->handle([
            'vat_type_id' => PHP_INT_MAX,
        ]);

        $this->assertInstanceOf(CheckFailure::class, $failure);
        $this->assertSame('VatType', $failure->checkName);
    }

    public function test_it_fails_for_an_id_that_does_not_name_a_supported_vat_type(): void
    {
        $now = now();
        DB::table('vat_types')->insert([
            'name' => 'other',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $otherVatTypeId = DB::table('vat_types')
            ->where('name', 'other')
            ->value('id');

        $failure = (new VatType())->handle([
            'vat_type_id' => (int) $otherVatTypeId,
        ]);

        $this->assertInstanceOf(CheckFailure::class, $failure);
        $this->assertSame('VatType', $failure->checkName);
    }

    public function test_it_fails_when_the_vat_type_id_is_missing_or_invalid(): void
    {
        $handler = new VatType();
        $invalidPayloads = [];
        $invalidPayloads[] = [];

        foreach ([null, 0, -1, '1', 1.5] as $vatTypeId) {
            $invalidPayloads[] = ['vat_type_id' => $vatTypeId];
        }

        $invalidPayloads[] = ['vat_type' => 'inclusive'];

        foreach ($invalidPayloads as $payload) {
            $failure = $handler->handle($payload);

            $this->assertInstanceOf(CheckFailure::class, $failure);
            $this->assertSame('VatType', $failure->checkName);
        }
    }
}
