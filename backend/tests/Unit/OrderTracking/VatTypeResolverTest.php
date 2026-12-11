<?php

namespace Tests\Unit\OrderTracking;

use App\Modules\OrderTracking\Chain\VatTypeResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VatTypeResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_resolves_a_known_vat_type(): void
    {
        $vatTypeId = DB::table('vat_types')
            ->where('name', 'inclusive')
            ->value('id');

        $this->assertNotNull($vatTypeId);
        $this->assertSame('inclusive', VatTypeResolver::resolve((int) $vatTypeId));
    }

    public function test_it_returns_null_for_an_unknown_id(): void
    {
        $this->assertNull(VatTypeResolver::resolve(PHP_INT_MAX));
    }

    public function test_it_returns_null_for_a_null_id(): void
    {
        $this->assertNull(VatTypeResolver::resolve(null));
    }
}
