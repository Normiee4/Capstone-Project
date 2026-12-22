<?php

namespace Tests\Feature\OrderTracking;

use App\Events\DealStageCompleted;
use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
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

class StageMoveTest extends TestCase
{
    use CreatesCatalog;
    use CreatesStageHeads;
    use RefreshDatabase;

    private const STAGES = [
        'lead_crm',
        'accounting',
        'purchasing',
        'inventory',
        'technical',
        'invoice',
        'delivery',
        'collection',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_ac235_accounting_moves_to_purchasing_only_after_approval(): void
    {
        $actor = $this->stageActor('accounting');
        $deal = $this->deal(['accounting' => 'in_progress']);
        $this->review($deal, $actor, approved: false);
        Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);

        $this->move($actor, $deal, 'accounting')
            ->assertStatus(422)
            ->assertExactJson([
                'check_name' => 'StageReady',
                'reason' => 'Approve the deal before moving it.',
            ]);
        $this->assertSame('in_progress', $this->statusOf($deal, 'accounting'));
        $this->assertSame('not_started', $this->statusOf($deal, 'purchasing'));
        $this->assertSame(1, $this->failedChecks($deal, 'accounting'));

        $this->setStatus($deal, 'accounting', 'ready');
        DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->update([
            'approved_by' => $actor->id,
            'approved_at' => now(),
        ]);
        Carbon::setTestNow(Carbon::parse('2026-12-21 09:00:00'));

        $response = $this->move($actor, $deal, 'accounting')->assertOk();

        $this->assertSame(['deal_id', 'stage', 'next_stage', 'stages'], array_keys($response->json()));
        $this->assertSame($deal->deal_id, $response->json('deal_id'));
        $this->assertSame('accounting', $response->json('stage'));
        $this->assertSame('purchasing', $response->json('next_stage'));
        $this->assertSame(self::STAGES, array_keys($response->json('stages')));
        $this->assertSame('done', $response->json('stages.accounting'));
        $this->assertSame('in_progress', $response->json('stages.purchasing'));

        $accounting = $this->stage($deal, 'accounting');
        $purchasing = $this->stage($deal, 'purchasing');
        $this->assertSame('done', $accounting->status);
        $this->assertTrue($accounting->completed_at->equalTo(Carbon::getTestNow()));
        $this->assertSame('in_progress', $purchasing->status);
        $this->assertTrue($purchasing->started_at->equalTo(Carbon::getTestNow()));

        $event = $this->movedEvent($deal, 'accounting');
        $this->assertSame(['stage' => 'accounting', 'next_stage' => 'purchasing'], $event->payload);
        $this->assertSame($actor->id, $event->actor_user_id);

        Event::assertDispatched(TrackingActionCompleted::class, fn (TrackingActionCompleted $e): bool => $e->stage === 'accounting'
            && $e->eventType === 'stage.moved');
        Event::assertDispatched(DealStageCompleted::class, fn (DealStageCompleted $e): bool => $e->stage->stage === 'accounting'
            && $e->eventType === 'stage.moved'
            && $e->actor?->id === $actor->id);
        Event::assertDispatchedTimes(DealStageCompleted::class, 1);
    }

    public function test_ac236_service_only_accounting_moves_straight_to_invoicing(): void
    {
        $actor = $this->stageActor('accounting');
        $deal = $this->deal(['accounting' => 'ready']);
        $this->review($deal, $actor, approved: true, serviceOnly: true);

        $response = $this->move($actor, $deal, 'accounting')->assertOk();

        $this->assertSame('invoice', $response->json('next_stage'));
        foreach (['purchasing', 'inventory', 'technical'] as $skipped) {
            $stage = $this->stage($deal, $skipped);
            $this->assertSame('not_required', $stage->status, $skipped);
            $this->assertNull($stage->started_at);
            $this->assertNull($stage->completed_at);
        }
        $this->assertSame('in_progress', $this->statusOf($deal, 'invoice'));
        $this->assertNotNull($this->stage($deal, 'invoice')->started_at);
        $this->assertSame('done', $this->statusOf($deal, 'accounting'));
    }

    public function test_ac237_purchasing_moves_to_inventory_only_when_ready(): void
    {
        $actor = $this->stageActor('purchasing');
        $deal = $this->deal(['accounting' => 'done', 'purchasing' => 'partial']);

        $this->move($actor, $deal, 'purchasing')
            ->assertStatus(422)
            ->assertJson([
                'check_name' => 'StageReady',
                'reason' => 'Generate POs for every deal item before moving the deal.',
            ]);
        $this->assertSame('not_started', $this->statusOf($deal, 'inventory'));

        $this->setStatus($deal, 'purchasing', 'ready');
        $response = $this->move($actor, $deal, 'purchasing')->assertOk();

        $this->assertSame('inventory', $response->json('next_stage'));
        $this->assertSame('done', $this->statusOf($deal, 'purchasing'));
        $this->assertSame('in_progress', $this->statusOf($deal, 'inventory'));
    }

    public function test_ac238_inventory_move_needs_the_technical_route(): void
    {
        $actor = $this->stageActor('inventory');
        $before = ['accounting' => 'done', 'purchasing' => 'done', 'inventory' => 'ready'];
        $withTechnical = $this->deal($before);
        $withoutTechnical = $this->deal($before);
        $eventsBefore = StageEvent::query()->count();

        $this->move($actor, $withTechnical, 'inventory')
            ->assertStatus(422)
            ->assertJsonValidationErrors('technical_required');
        $this->move($actor, $withTechnical, 'inventory', ['technical_required' => 'maybe'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('technical_required');
        $this->assertSame($eventsBefore, StageEvent::query()->count());
        $this->assertSame('ready', $this->statusOf($withTechnical, 'inventory'));

        $this->move($actor, $withTechnical, 'inventory', ['technical_required' => true])
            ->assertOk()
            ->assertJson(['next_stage' => 'technical']);
        $this->assertSame('done', $this->statusOf($withTechnical, 'inventory'));
        $this->assertSame('in_progress', $this->statusOf($withTechnical, 'technical'));
        $this->assertSame('not_started', $this->statusOf($withTechnical, 'invoice'));
        $this->assertSame(
            ['stage' => 'inventory', 'next_stage' => 'technical', 'technical_required' => true],
            $this->movedEvent($withTechnical, 'inventory')->payload,
        );

        $this->move($actor, $withoutTechnical, 'inventory', ['technical_required' => false])
            ->assertOk()
            ->assertJson(['next_stage' => 'invoice']);
        $technical = $this->stage($withoutTechnical, 'technical');
        $this->assertSame('not_required', $technical->status);
        $this->assertNull($technical->started_at);
        $this->assertNull($technical->completed_at);
        $this->assertSame('in_progress', $this->statusOf($withoutTechnical, 'invoice'));
        $this->assertFalse($this->movedEvent($withoutTechnical, 'inventory')->payload['technical_required']);
    }

    public function test_ac239_technical_invoicing_and_delivery_move_in_turn(): void
    {
        $deal = $this->deal([
            'accounting' => 'done',
            'purchasing' => 'done',
            'inventory' => 'done',
            'technical' => 'ready',
        ]);
        $this->stage($deal, 'technical')->forceFill(['started_at' => Carbon::parse('2026-12-21 08:00:00')])->save();
        Carbon::setTestNow(Carbon::parse('2026-12-21 08:30:00'));

        $this->move($this->stageHead('technical'), $deal, 'technical')->assertOk()->assertJson(['next_stage' => 'invoice']);
        $technical = $this->stage($deal, 'technical');
        $this->assertSame('done', $technical->status);
        $this->assertTrue($technical->completed_at->equalTo(Carbon::getTestNow()));
        $this->actingAs($this->actor('super_admin'), 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/technical")
            ->assertOk()
            ->assertJson(['duration_seconds' => 1800]);

        $this->setStatus($deal, 'invoice', 'ready');
        $this->move($this->stageHead('invoice'), $deal, 'invoice')->assertOk()->assertJson(['next_stage' => 'delivery']);
        $this->assertSame('done', $this->statusOf($deal, 'invoice'));
        $this->assertSame('in_progress', $this->statusOf($deal, 'delivery'));

        $this->setStatus($deal, 'delivery', 'ready');
        $this->move($this->stageHead('delivery'), $deal, 'delivery')->assertOk()->assertJson(['next_stage' => 'collection']);
        $this->assertSame('done', $this->statusOf($deal, 'delivery'));
        $this->assertNotNull($this->stage($deal, 'delivery')->completed_at);
        $this->assertSame('in_progress', $this->statusOf($deal, 'collection'));
    }

    public function test_ac240_unfinished_stages_fail_stage_ready_with_their_reason(): void
    {
        $cases = [
            ['technical', 'in_progress', 'Approve the technical work before moving the deal.'],
            ['invoice', 'partial', 'Issue the invoice before moving the deal.'],
            ['delivery', 'in_progress', 'Confirm the delivery before moving the deal.'],
            ['inventory', 'partial', 'Receive every PO in full before moving the deal.'],
            ['accounting', 'returned', 'Approve the deal before moving it.'],
        ];

        foreach ($cases as [$stageKey, $status, $reason]) {
            $deal = $this->deal([$stageKey => $status]);
            $body = $stageKey === 'inventory' ? ['technical_required' => false] : [];

            $this->move($this->stageHead($stageKey), $deal, $stageKey, $body)
                ->assertStatus(422)
                ->assertExactJson(['check_name' => 'StageReady', 'reason' => $reason]);

            $this->assertSame($status, $this->statusOf($deal, $stageKey), $stageKey);
            $this->assertSame(1, $this->failedChecks($deal, $stageKey), $stageKey);
            $this->assertSame(0, StageEvent::query()
                ->where('deal_id', $deal->deal_id)
                ->where('event_type', 'stage.moved')
                ->count());
        }
    }

    public function test_ac241_done_skipped_or_inactive_deals_return_409(): void
    {
        $accountingHead = $this->stageHead('accounting');
        $done = $this->deal(['accounting' => 'done']);
        $skipped = $this->deal(['accounting' => 'done', 'technical' => 'not_required']);
        $cancelled = $this->deal(['accounting' => 'ready']);
        $cancelled->forceFill(['status' => 'cancelled'])->save();
        $eventsBefore = StageEvent::query()->count();

        $this->move($accountingHead, $done, 'accounting')->assertStatus(409);
        $this->move($this->stageHead('technical'), $skipped, 'technical')->assertStatus(409);
        $this->move($accountingHead, $cancelled, 'accounting')->assertStatus(409);

        $this->assertSame($eventsBefore, StageEvent::query()->count());
        $this->assertSame('ready', $this->statusOf($cancelled, 'accounting'));
    }

    public function test_ac242_lead_crm_and_unknown_stages_return_404(): void
    {
        // Collection is movable since v7.2 ("Close deal", DepartmentAccessTest).
        $actor = $this->stageHead('collection');
        $deal = $this->deal(['collection' => 'in_progress']);
        $eventsBefore = StageEvent::query()->count();

        foreach (['lead_crm', 'shipping'] as $stageKey) {
            $this->move($actor, $deal, $stageKey)->assertNotFound();
        }

        $this->assertSame($eventsBefore, StageEvent::query()->count());
    }

    public function test_ac243_only_users_who_can_act_on_the_stage_may_move_it(): void
    {
        $deal = $this->deal(['accounting' => 'done', 'purchasing' => 'ready']);

        $this->postJson($this->url($deal, 'purchasing'))->assertUnauthorized();
        $this->move($this->stageActor('inventory'), $deal, 'purchasing')->assertForbidden();
        $this->move($this->actor('employee'), $deal, 'purchasing')->assertForbidden();
        $this->assertSame('ready', $this->statusOf($deal, 'purchasing'));
        $this->assertSame(0, StageEvent::query()->where('deal_id', $deal->deal_id)->count());

        $this->move($this->stageActor('purchasing'), $deal, 'purchasing')->assertOk();

        // v7.2: a head without that department, and a super admin, may not move it.
        foreach (['dept_head', 'super_admin'] as $role) {
            $other = $this->deal(['accounting' => 'done', 'purchasing' => 'ready']);
            $this->move($this->actor($role), $other, 'purchasing')->assertForbidden();
        }
    }

    public function test_ac245_a_ready_stage_takes_no_more_work(): void
    {
        $purchasing = $this->deal(['accounting' => 'done', 'purchasing' => 'ready']);
        $this->review($purchasing, $this->actor('super_admin'), approved: true);
        $item = $purchasing->items()->create([
            'product_name' => 'Move Synthetic Unit',
            'quantity' => 1,
            'unit_price' => '100.00',
        ]);

        $this->actingAs($this->stageActor('purchasing'), 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$purchasing->deal_id}/purchase-orders", [
                'po_number' => 'PO-READY-1',
                'source_type' => 'customer_order',
                'supplier_id' => $this->supplier()->supplier_id,
                'salesperson_name' => 'Synthetic Agent',
                'deal_remark' => 'Synthetic remark',
                'items' => [[
                    'deal_item_id' => $item->deal_item_id,
                    'product_id' => $this->product()->product_id,
                    'quantity_ordered' => 1,
                    'unit_cost' => '50.00',
                ]],
            ])
            ->assertForbidden();
        $this->assertSame(0, $purchasing->purchaseOrders()->count());

        $technical = $this->deal(['inventory' => 'done', 'technical' => 'ready']);
        $this->actingAs($this->stageHead('technical'), 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$technical->deal_id}/technical/approve")
            ->assertStatus(409);
        $this->assertSame('ready', $this->statusOf($technical, 'technical'));
    }

    public function test_ac247_the_timeline_returns_stage_moved(): void
    {
        $actor = $this->stageActor('accounting');
        $deal = $this->deal(['accounting' => 'ready']);
        $this->review($deal, $actor, approved: true);
        $this->move($actor, $deal, 'accounting')->assertOk();

        $timeline = $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/timeline")
            ->assertOk()
            ->json('data.timeline');

        $moved = collect($timeline)->firstWhere('type', 'stage.moved');
        $this->assertNotNull($moved);
        $this->assertSame(['event_id', 'type', 'stage', 'user_id', 'user_name', 'occurred_at'], array_keys($moved));
        $this->assertSame('accounting', $moved['stage']);
        $this->assertSame($actor->id, $moved['user_id']);
    }

    private function move(User $actor, Deal $deal, string $stageKey, array $body = [])
    {
        return $this->actingAs($actor, 'sanctum')->postJson($this->url($deal, $stageKey), $body);
    }

    private function url(Deal $deal, string $stageKey): string
    {
        return "/api/v1/order-tracking/deals/{$deal->deal_id}/stages/{$stageKey}/move";
    }

    private function actor(string $roleName): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $roleName)->value('role_id'),
            'status' => 'active',
        ]);
    }

    /**
     * Only the stage's department head moves it (v7.2).
     */
    private function stageActor(string $stageKey): User
    {
        return $this->stageHead($stageKey);
    }

    /**
     * @param  array<string, string>  $statuses  stages not listed are not_started; lead_crm is done
     */
    private function deal(array $statuses): Deal
    {
        $deal = Deal::create([
            'deal_number' => 'Move Deal '.uniqid(),
            'bitrix_client_ref' => 'move-client-'.uniqid(),
            'status' => 'active',
            'imported_at' => now(),
        ]);

        $deal->stages()->createMany(array_map(
            static fn (string $stageKey): array => [
                'stage' => $stageKey,
                'status' => $statuses[$stageKey] ?? ($stageKey === 'lead_crm' ? 'done' : 'not_started'),
            ],
            self::STAGES,
        ));

        return $deal;
    }

    private function review(Deal $deal, User $actor, bool $approved, bool $serviceOnly = false): void
    {
        DB::table('deal_reviews')->insert([
            'deal_id' => $deal->deal_id,
            'validated_by' => $actor->id,
            'validated_at' => now(),
            'approved_by' => $approved ? $actor->id : null,
            'approved_at' => $approved ? now() : null,
            'service_only' => $serviceOnly,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function stage(Deal $deal, string $stageKey)
    {
        return $deal->stages()->where('stage', $stageKey)->firstOrFail();
    }

    private function statusOf(Deal $deal, string $stageKey): string
    {
        return $this->stage($deal, $stageKey)->status;
    }

    private function setStatus(Deal $deal, string $stageKey, string $status): void
    {
        $deal->stages()->where('stage', $stageKey)->update(['status' => $status]);
    }

    private function failedChecks(Deal $deal, string $stageKey): int
    {
        return StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', $stageKey)
            ->where('event_type', 'check.failed')
            ->get()
            ->filter(fn (StageEvent $event): bool => ($event->payload['check_name'] ?? null) === 'StageReady')
            ->count();
    }

    private function movedEvent(Deal $deal, string $stageKey): StageEvent
    {
        return StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', $stageKey)
            ->where('event_type', 'stage.moved')
            ->sole();
    }
}
