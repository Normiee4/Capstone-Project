<?php

namespace Tests\Feature\OrderTracking;

use App\Models\OrderTracking\StageEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StageEventTimeTest extends TestCase
{
    use RefreshDatabase;

    // The column's database default follows the MySQL server clock, which is
    // not UTC on every machine; the app clock is the one the timeline reads.
    public function test_event_time_comes_from_the_app_clock_not_the_database_clock(): void
    {
        $this->travelTo('2026-01-15 03:04:05');

        $event = StageEvent::create([
            'deal_id' => null,
            'stage' => 'lead_crm',
            'event_type' => 'check.failed',
            'payload' => ['bitrix_deal_id' => '1', 'deal_number' => 'Deal #1', 'import_failure_id' => 1],
        ]);

        $this->assertSame('2026-01-15T03:04:05.000000Z', $event->fresh()->created_at->toISOString());
    }
}
