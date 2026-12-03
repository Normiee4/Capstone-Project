<?php

namespace Tests\Unit\OrderTracking;

use App\Models\OrderTracking\Deal;
use App\Modules\OrderTracking\Chain\CheckFailure;
use App\Modules\OrderTracking\Chain\DuplicateDeal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DuplicateDealHandlerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_passes_when_the_deal_number_is_not_imported(): void
    {
        $handler = new DuplicateDeal();

        $this->assertNull($handler->handle([
            'deal_number' => 'Deal #52837',
            'bitrix_deal_id' => '52837',
        ]));
    }

    public function test_it_maps_to_ac02_and_stops_when_the_deal_number_already_exists(): void
    {
        Deal::create([
            'deal_number' => 'Deal #52837',
            'bitrix_deal_id' => '52837',
            'bitrix_client_ref' => 'CLIENT-100',
            'status' => 'active',
            'imported_at' => now(),
        ]);

        $handler = new DuplicateDeal();

        $failure = $handler->handle([
            'deal_number' => 'Deal #52837',
            'bitrix_deal_id' => '52838',
        ]);

        $this->assertInstanceOf(CheckFailure::class, $failure);
        $this->assertSame('DuplicateDeal', $failure->checkName);
        $this->assertSame('The deal number is already imported.', $failure->reason);
    }
}
