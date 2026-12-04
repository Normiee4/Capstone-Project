<?php

namespace Tests\Feature\OrderTracking;

use App\Events\TrackingActionCompleted;
use App\Events\DealStageCompleted;
use App\Models\OrderTracking\DealStage;
use App\Models\OrderTracking\StageEvent;
use App\Models\Permission;
use App\Models\OrderTracking\ImportFailure;
use App\Modules\OrderTracking\Services\DealImportService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class DealImportAfterCommitTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
    }

    protected function tearDown(): void
    {
        DealStage::query()->where('stage', 'technical')->delete();
        StageEvent::query()->whereNull('deal_id')->delete();
        Permission::query()->where('scope', 'own')->delete();

        parent::tearDown();
    }

    public function test_import_events_dispatch_only_after_the_transaction_commits(): void
    {
        $transactionLevel = null;
        $stageCompletedTransactionLevel = null;
        Event::listen(TrackingActionCompleted::class, function () use (&$transactionLevel): void {
            $transactionLevel = DB::transactionLevel();
        });
        Event::listen(DealStageCompleted::class, function () use (&$stageCompletedTransactionLevel): void {
            $stageCompletedTransactionLevel = DB::transactionLevel();
        });

        app(DealImportService::class)->import([
            'bitrix_deal_id' => 'bitrix-52837',
            'deal_number' => 'Deal #52837',
            'bitrix_client_ref' => 'client-100',
            'stage_name' => 'Deal won',
            'client_exists' => true,
            'items' => [
                ['product_name' => 'Router', 'quantity' => 2, 'unit_price' => 150.25],
            ],
        ]);

        $this->assertSame(0, $transactionLevel);
        $this->assertSame(0, $stageCompletedTransactionLevel);
    }

    public function test_failed_import_event_dispatches_after_failure_transaction_commits(): void
    {
        $eventType = null;
        $transactionLevel = null;
        Event::listen(TrackingActionCompleted::class, function (TrackingActionCompleted $event) use (&$eventType, &$transactionLevel): void {
            $eventType = $event->eventType;
            $transactionLevel = DB::transactionLevel();
        });

        $result = app(DealImportService::class)->import([
            'bitrix_deal_id' => 'bitrix-52838',
            'deal_number' => 'Deal #52838',
            'bitrix_client_ref' => 'client-100',
            'stage_name' => 'In Progress',
            'client_exists' => true,
            'items' => [
                ['product_name' => 'Router', 'quantity' => 2, 'unit_price' => 150.25],
            ],
        ]);

        $this->assertInstanceOf(ImportFailure::class, $result);
        $this->assertSame('check.failed', $eventType);
        $this->assertSame(0, $transactionLevel);
    }
}
