<?php

namespace Tests\Unit\OrderTracking;

use App\Modules\OrderTracking\Chain\DealStage;
use App\Modules\OrderTracking\Chain\CheckFailure;
use PHPUnit\Framework\TestCase;

class DealStageHandlerTest extends TestCase
{
    public function test_it_maps_to_ac01_and_passes_for_a_sanitized_deal_won_stage(): void
    {
        $handler = new DealStage();

        $this->assertNull($handler->handle([
            'stage_name' => "Deal\u{200B}\u{200C}\u{200D}\u{2060}\u{FEFF} \u{00A0} Won",
        ]));
    }

    public function test_it_fails_when_the_deal_has_not_reached_deal_won(): void
    {
        $handler = new DealStage();

        $failure = $handler->handle([
            'stage_name' => 'In Progress',
        ]);

        $this->assertInstanceOf(CheckFailure::class, $failure);
        $this->assertSame('DealStage', $failure->checkName);
        $this->assertSame('The deal has not reached Deal won.', $failure->reason);
    }
}
