<?php

namespace Tests\Feature\OrderTracking;

use App\Events\DealStageCompleted;
use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\StageAssignment;
use App\Models\OrderTracking\StageEvent;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\OrderTrackingLookupSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class TechnicalStageTest extends TestCase
{
    use CreatesStageHeads;
    use HandlesDeals;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);
    }

    public function test_ac141_route_inventory_done_to_technical_in_progress(): void
    {
        $actor = $this->inventoryActor();
        $deal = $this->deal('done');
        $this->dealItem($deal);
        Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:10:00'));

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/inventory/route", [
                'technical_required' => true,
            ])
            ->assertOk();

        $this->assertSame(
            ['deal_id', 'technical_required', 'stages'],
            array_keys($response->json()),
        );
        $this->assertSame($deal->deal_id, $response->json('deal_id'));
        $this->assertTrue($response->json('technical_required'));
        $this->assertSame(
            ['inventory', 'technical', 'invoice'],
            array_keys($response->json('stages')),
        );
        $this->assertSame('done', $response->json('stages.inventory'));
        $this->assertSame('in_progress', $response->json('stages.technical'));
        $this->assertSame('not_started', $response->json('stages.invoice'));

        $inventory = $deal->stages()->where('stage', 'inventory')->firstOrFail();
        $technical = $deal->stages()->where('stage', 'technical')->firstOrFail();
        $invoice = $deal->stages()->where('stage', 'invoice')->firstOrFail();
        $this->assertSame('done', $inventory->status);
        $this->assertSame('in_progress', $technical->status);
        $this->assertTrue($technical->started_at->equalTo(Carbon::getTestNow()));
        $this->assertNull($technical->completed_at);
        $this->assertSame('not_started', $invoice->status);
        $this->assertNull($invoice->started_at);

        $event = StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'inventory')
            ->where('event_type', 'technical.routed')
            ->firstOrFail();
        $this->assertSame(['technical_required'], array_keys($event->payload));
        $this->assertTrue($event->payload['technical_required']);

        Event::assertDispatchedTimes(TrackingActionCompleted::class, 1);
        Event::assertDispatched(TrackingActionCompleted::class, function (TrackingActionCompleted $event) use ($deal, $actor): bool {
            return $event->deal?->deal_id === $deal->deal_id
                && $event->stage === 'inventory'
                && $event->actor?->id === $actor->id
                && $event->eventType === 'technical.routed';
        });
        Event::assertNotDispatched(DealStageCompleted::class);
        Carbon::setTestNow();
    }

    public function test_ac142_route_inventory_done_to_skip_technical(): void
    {
        $actor = $this->inventoryActor();
        $deal = $this->deal('done');
        $this->dealItem($deal);
        Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:20:00'));

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/inventory/route", [
                'technical_required' => false,
            ])
            ->assertOk();

        $this->assertSame(
            ['deal_id', 'technical_required', 'stages'],
            array_keys($response->json()),
        );
        $this->assertFalse($response->json('technical_required'));
        $this->assertSame('done', $response->json('stages.inventory'));
        $this->assertSame('not_required', $response->json('stages.technical'));
        $this->assertSame('in_progress', $response->json('stages.invoice'));

        $technical = $deal->stages()->where('stage', 'technical')->firstOrFail();
        $invoice = $deal->stages()->where('stage', 'invoice')->firstOrFail();
        $this->assertSame('not_required', $technical->status);
        $this->assertNull($technical->started_at);
        $this->assertNull($technical->completed_at);
        $this->assertSame('in_progress', $invoice->status);
        $this->assertTrue($invoice->started_at->equalTo(Carbon::getTestNow()));
        $this->assertNull($invoice->completed_at);

        $event = StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'inventory')
            ->where('event_type', 'technical.routed')
            ->firstOrFail();
        $this->assertSame(['technical_required'], array_keys($event->payload));
        $this->assertFalse($event->payload['technical_required']);

        Event::assertDispatchedTimes(TrackingActionCompleted::class, 1);
        Event::assertNotDispatched(DealStageCompleted::class);
        Carbon::setTestNow();
    }

    public function test_ac143_inventory_not_done_returns_422_without_changes(): void
    {
        $actor = $this->inventoryActor();
        $deal = $this->deal('partial');
        $before = $this->technicalSnapshot($deal);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/inventory/route", [
                'technical_required' => true,
            ])
            ->assertUnprocessable();

        $this->assertEquals($before, $this->technicalSnapshot($deal));
    }

    public function test_ac144_already_routed_returns_409_without_changes(): void
    {
        foreach ([true, false] as $technicalRequired) {
            $actor = $this->inventoryActor();
            $deal = $this->deal('done');
            $deal->stages()->where('stage', 'technical')->update([
                'status' => 'in_progress',
                'started_at' => now(),
            ]);
            $before = $this->technicalSnapshot($deal);

            $this->actingAs($actor, 'sanctum')
                ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/inventory/route", [
                    'technical_required' => $technicalRequired,
                ])
                ->assertConflict();

            $this->assertEquals($before, $this->technicalSnapshot($deal));
        }
    }

    public function test_ac145_unauthenticated_wrong_assignment_and_missing_boolean_return_no_changes(): void
    {
        $deal = $this->deal('done');
        $before = $this->technicalSnapshot($deal);

        $this->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/inventory/route", [
            'technical_required' => true,
        ])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
        $this->assertEquals($before, $this->technicalSnapshot($deal));

        $differentStageEmployee = $this->actor('employee');
        StageAssignment::create([
            'user_id' => $differentStageEmployee->id,
            'stage' => 'purchasing',
        ]);
        $this->actingAs($differentStageEmployee, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/inventory/route", [
                'technical_required' => true,
            ])
            ->assertForbidden();
        $this->assertEquals($before, $this->technicalSnapshot($deal));

        $actor = $this->inventoryActor();
        $before = $this->technicalSnapshot($deal); // the actor now handles Inventory
        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/inventory/route", [])
            ->assertUnprocessable();
        $this->assertEquals($before, $this->technicalSnapshot($deal));
    }

    public function test_ac146_technical_approval_makes_technical_ready_and_the_move_starts_invoice(): void
    {
        $actor = $this->technicalActor();
        $deal = $this->deal('done');
        $technical = $deal->stages()->where('stage', 'technical')->firstOrFail();
        $technical->update([
            'status' => 'in_progress',
            'started_at' => Carbon::parse('2026-12-14 10:00:00'),
            'completed_at' => null,
        ]);
        $this->dealItem($deal);
        Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:45:30'));

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/technical/approve")
            ->assertOk();

        $this->assertSame(
            ['deal_id', 'approved_by', 'approved_at', 'stages'],
            array_keys($response->json()),
        );
        $this->assertSame($deal->deal_id, $response->json('deal_id'));
        $this->assertSame($actor->id, $response->json('approved_by'));
        $this->assertSame(
            ['technical', 'invoice'],
            array_keys($response->json('stages')),
        );
        $this->assertSame('ready', $response->json('stages.technical'));
        $this->assertSame('not_started', $response->json('stages.invoice'));

        $technical->refresh();
        $invoice = $deal->stages()->where('stage', 'invoice')->firstOrFail();
        $this->assertSame('ready', $technical->status);
        $this->assertTrue($technical->started_at->equalTo(Carbon::parse('2026-12-14 10:00:00')));
        $this->assertNull($technical->completed_at);
        $this->assertSame('not_started', $invoice->status);
        $this->assertNull($invoice->started_at);
        $this->assertNull($invoice->completed_at);

        $approvedAt = Carbon::parse($response->json('approved_at'));
        $this->assertTrue($approvedAt->equalTo(Carbon::getTestNow()));

        $event = StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'technical')
            ->where('event_type', 'technical.approved')
            ->firstOrFail();
        $this->assertEqualsCanonicalizing(['approved_by', 'approved_at'], array_keys($event->payload));
        $this->assertSame($actor->id, $event->payload['approved_by']);
        $this->assertTrue(Carbon::parse($event->payload['approved_at'])->equalTo(Carbon::getTestNow()));

        Event::assertDispatchedTimes(TrackingActionCompleted::class, 1);
        Event::assertNotDispatched(DealStageCompleted::class);
        Event::assertDispatched(TrackingActionCompleted::class, function (TrackingActionCompleted $event) use ($deal, $actor): bool {
            return $event->deal?->deal_id === $deal->deal_id
                && $event->stage === 'technical'
                && $event->actor?->id === $actor->id
                && $event->eventType === 'technical.approved';
        });

        Carbon::setTestNow(Carbon::parse('2026-12-14 10:50:00'));
        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/stages/technical/move")
            ->assertOk();

        $technical->refresh();
        $invoice->refresh();
        $this->assertSame('done', $technical->status);
        $this->assertTrue($technical->completed_at->equalTo(Carbon::getTestNow()));
        $this->assertSame('in_progress', $invoice->status);
        $this->assertTrue($invoice->started_at->equalTo(Carbon::getTestNow()));
        Event::assertDispatchedTimes(DealStageCompleted::class, 1);

        Carbon::setTestNow();
    }

    public function test_ac147_ready_done_not_started_and_not_required_approval_statuses(): void
    {
        foreach (['ready', 'done', 'not_started', 'not_required'] as $status) {
            $actor = $this->technicalActor();
            $deal = $this->deal('done');
            $deal->stages()->where('stage', 'technical')->update([
                'status' => $status,
                'started_at' => in_array($status, ['ready', 'done'], true) ? Carbon::parse('2026-12-14 09:00:00') : null,
                'completed_at' => $status === 'done' ? Carbon::parse('2026-12-14 09:30:00') : null,
            ]);
            $before = $this->technicalSnapshot($deal);

            $response = $this->actingAs($actor, 'sanctum')
                ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/technical/approve");

            if (in_array($status, ['ready', 'done'], true)) {
                $response->assertConflict();
            } else {
                $response->assertForbidden();
            }
            $this->assertEquals($before, $this->technicalSnapshot($deal));
        }
    }

    public function test_ac148_unauthenticated_and_wrong_assignment_cannot_approve(): void
    {
        $deal = $this->deal('done');
        $deal->stages()->where('stage', 'technical')->update([
            'status' => 'in_progress',
            'started_at' => now(),
        ]);
        $before = $this->technicalSnapshot($deal);

        $this->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/technical/approve")
            ->assertUnauthorized();
        $this->assertEquals($before, $this->technicalSnapshot($deal));

        $differentStageEmployee = $this->actor('employee');
        StageAssignment::create([
            'user_id' => $differentStageEmployee->id,
            'stage' => 'inventory',
        ]);
        $this->actingAs($differentStageEmployee, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/technical/approve")
            ->assertForbidden();
        $this->assertEquals($before, $this->technicalSnapshot($deal));
    }

    public function test_ac149_technical_read_shape_before_during_and_after(): void
    {
        $actor = $this->actor('super_admin');
        $deal = $this->deal('done');
        $technical = $deal->stages()->where('stage', 'technical')->firstOrFail();
        $item = $this->dealItem($deal);

        $before = $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/technical")
            ->assertOk();
        $this->assertTechnicalReadShape($before, $deal, $item, 'not_started', null, null, null);

        $startedAt = Carbon::parse('2026-12-14 11:15:00');
        $technical->update(['status' => 'in_progress', 'started_at' => $startedAt, 'completed_at' => null]);
        $during = $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/technical")
            ->assertOk();
        $this->assertTechnicalReadShape($during, $deal, $item, 'in_progress', $startedAt, null, null);

        $completedAt = Carbon::parse('2026-12-14 11:20:45');
        $technical->update(['status' => 'done', 'started_at' => $startedAt, 'completed_at' => $completedAt]);
        $after = $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/technical")
            ->assertOk();
        $this->assertTechnicalReadShape($after, $deal, $item, 'done', $startedAt, $completedAt, 345);

        $this->assertSame(0, StageEvent::query()->where('deal_id', $deal->deal_id)->count());
        $this->assertSame('done', $deal->stages()->where('stage', 'inventory')->value('status'));
    }

    public function test_ac150_not_required_status_can_be_saved_for_existing_deal_stages(): void
    {
        $deal = $this->deal('done');
        $technical = $deal->stages()->where('stage', 'technical')->firstOrFail();

        $technical->status = 'not_required';
        $technical->started_at = null;
        $technical->completed_at = null;
        $technical->save();

        $saved = DB::table('deal_stages')->where('deal_stage_id', $technical->deal_stage_id)->first();
        $this->assertSame('not_required', $saved->status);
        $this->assertNull($saved->started_at);
        $this->assertNull($saved->completed_at);
        $this->assertSame('done', DB::table('deal_stages')
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'inventory')
            ->value('status'));
    }

    private function actor(string $roleName): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $roleName)->value('role_id'),
            'status' => 'active',
        ]);
    }

    private function inventoryActor(): User
    {
        $actor = $this->actor('employee');
        StageAssignment::create(['user_id' => $actor->id, 'stage' => 'inventory']);

        return $this->handleStage($actor, 'inventory');
    }

    /**
     * Only the Technical head approves technical work (v7.2).
     */
    private function technicalActor(): User
    {
        return $this->stageHead('technical');
    }

    private function deal(string $inventoryStatus): Deal
    {
        $deal = Deal::create([
            'deal_number' => 'Technical Deal '.uniqid(),
            'bitrix_client_ref' => 'technical-client-'.uniqid(),
            'status' => 'active',
            'imported_at' => now(),
        ]);

        $deal->stages()->createMany([
            ['stage' => 'accounting', 'status' => 'done'],
            ['stage' => 'purchasing', 'status' => 'done'],
            ['stage' => 'inventory', 'status' => $inventoryStatus],
            ['stage' => 'technical', 'status' => 'not_started'],
            ['stage' => 'invoice', 'status' => 'not_started'],
            ['stage' => 'delivery', 'status' => 'not_started'],
            ['stage' => 'collection', 'status' => 'not_started'],
        ]);

        return $deal;
    }

    private function dealItem(Deal $deal): object
    {
        return $deal->items()->create([
            'product_name' => 'Technical Synthetic Unit',
            'quantity' => 3,
            'unit_price' => '125.00',
        ]);
    }

    private function technicalSnapshot(Deal $deal): array
    {
        return [
            'stages' => DB::table('deal_stages')
                ->where('deal_id', $deal->deal_id)
                ->orderBy('deal_stage_id')
                ->get()
                ->toArray(),
            'events' => DB::table('stage_events')
                ->where('deal_id', $deal->deal_id)
                ->orderBy('event_id')
                ->get()
                ->toArray(),
        ];
    }

    private function assertTechnicalReadShape(
        $response,
        Deal $deal,
        object $item,
        string $status,
        ?Carbon $startedAt,
        ?Carbon $completedAt,
        ?int $durationSeconds,
    ): void {
        $this->assertSame(
            ['deal_id', 'deal_number', 'status', 'started_at', 'completed_at', 'duration_seconds', 'items'],
            array_keys($response->json()),
        );
        $this->assertSame($deal->deal_id, $response->json('deal_id'));
        $this->assertSame($deal->deal_number, $response->json('deal_number'));
        $this->assertSame($status, $response->json('status'));
        if ($startedAt === null) {
            $this->assertNull($response->json('started_at'));
        } else {
            $this->assertTrue(Carbon::parse($response->json('started_at'))->equalTo($startedAt));
        }
        if ($completedAt === null) {
            $this->assertNull($response->json('completed_at'));
        } else {
            $this->assertTrue(Carbon::parse($response->json('completed_at'))->equalTo($completedAt));
        }
        $this->assertSame($durationSeconds, $response->json('duration_seconds'));
        $this->assertSame(
            ['deal_item_id', 'product_name', 'quantity'],
            array_keys($response->json('items.0')),
        );
        $this->assertSame($item->deal_item_id, $response->json('items.0.deal_item_id'));
        $this->assertSame('Technical Synthetic Unit', $response->json('items.0.product_name'));
        $this->assertSame(3, $response->json('items.0.quantity'));
    }
}
