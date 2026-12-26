<?php

namespace Tests\Feature\OrderTracking;

use App\Events\TrackingActionCompleted;
use App\Models\Department;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealStage;
use App\Models\OrderTracking\StageAssignment;
use App\Models\OrderTracking\StageEvent;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\OrderTrackingLookupSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Deal handlers: claiming a deal at a stage (deal-handlers.md, v7.5).
 */
class DealHandlerTest extends TestCase
{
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
        Carbon::setTestNow(Carbon::parse('2026-12-26 09:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_ac341_first_claim_makes_the_employee_the_handler(): void
    {
        Event::fake([TrackingActionCompleted::class]);
        $ana = $this->employee('delivery');
        $deal = $this->deal(['delivery' => 'in_progress']);
        $before = $this->stageRow($deal, 'delivery')->only(['status', 'started_at', 'completed_at']);

        $response = $this->setHandler($ana, $deal, 'delivery', $ana->id)->assertOk();

        $this->assertSame([
            'deal_id' => $deal->deal_id,
            'stage' => 'delivery',
            'status' => 'in_progress',
            'handler' => ['id' => $ana->id, 'name' => $ana->name],
        ], $response->json('data'));
        $row = $this->stageRow($deal, 'delivery');
        $this->assertSame($ana->id, $row->handler_user_id);
        $this->assertEquals($before, $row->only(['status', 'started_at', 'completed_at']));
        $event = $this->onlyEvent($deal, 'stage.claimed');
        $this->assertSame('delivery', $event->stage);
        $this->assertSame($ana->id, $event->actor_user_id);
        $this->assertPayload(['from_user_id' => null, 'to_user_id' => $ana->id], $event);
        Event::assertDispatched(TrackingActionCompleted::class, fn ($e) => $e->eventType === 'stage.claimed');
    }

    public function test_ac342_a_second_claim_is_refused_with_the_handlers_name(): void
    {
        $ana = $this->employee('delivery', 'Ana Cruz');
        $ben = $this->employee('delivery');
        $deal = $this->deal(['delivery' => 'in_progress']);
        $this->setHandler($ana, $deal, 'delivery', $ana->id)->assertOk();

        $this->setHandler($ben, $deal, 'delivery', $ben->id)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Ana Cruz is already handling this deal.');

        $this->assertSame($ana->id, $this->stageRow($deal, 'delivery')->handler_user_id);
        $this->assertSame(1, StageEvent::query()->where('deal_id', $deal->deal_id)->count());
    }

    public function test_ac343_an_assigned_employee_works_on_a_deal_only_after_claiming_it(): void
    {
        $ana = $this->employee('accounting');
        $deal = $this->deal(['accounting' => 'in_progress']);
        $before = StageEvent::query()->count();

        $this->unpaidDeals($ana, $deal)->assertForbidden();
        $this->assertSame($before, StageEvent::query()->count());

        $this->setHandler($ana, $deal, 'accounting', $ana->id)->assertOk();
        $this->unpaidDeals($ana, $deal)->assertOk();
    }

    public function test_ac344_an_employee_cannot_work_on_a_deal_someone_else_handles(): void
    {
        $ana = $this->employee('accounting');
        $ben = $this->employee('accounting');
        $deal = $this->deal(['accounting' => 'in_progress']);
        $this->setHandler($ana, $deal, 'accounting', $ana->id)->assertOk();
        $before = StageEvent::query()->count();

        $this->unpaidDeals($ben, $deal)->assertForbidden();
        $this->actingAs($ben, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/accounting/validate", [])
            ->assertForbidden();

        $this->assertSame($before, StageEvent::query()->count());
        $this->assertDatabaseMissing('deal_reviews', ['deal_id' => $deal->deal_id]);
    }

    public function test_ac345_the_head_works_on_any_deal_of_their_stage(): void
    {
        $head = $this->stageHead('accounting');
        $ana = $this->employee('accounting');
        $unclaimed = $this->deal(['accounting' => 'in_progress']);
        $claimed = $this->deal(['accounting' => 'in_progress']);
        $this->setHandler($ana, $claimed, 'accounting', $ana->id)->assertOk();

        $this->unpaidDeals($head, $unclaimed)->assertOk();
        $this->unpaidDeals($head, $claimed)->assertOk();

        $this->assertNull($this->stageRow($unclaimed, 'accounting')->handler_user_id);
        $this->assertSame($ana->id, $this->stageRow($claimed, 'accounting')->handler_user_id);
    }

    public function test_ac346_only_the_handler_or_the_head_releases_a_deal(): void
    {
        $ana = $this->employee('delivery');
        $ben = $this->employee('delivery');
        $deal = $this->deal(['delivery' => 'in_progress']);
        $this->setHandler($ana, $deal, 'delivery', $ana->id)->assertOk();

        $this->setHandler($ben, $deal, 'delivery', null)->assertForbidden();
        $this->assertSame($ana->id, $this->stageRow($deal, 'delivery')->handler_user_id);

        $this->setHandler($ana, $deal, 'delivery', null)
            ->assertOk()
            ->assertJsonPath('data.handler', null);

        $this->assertNull($this->stageRow($deal, 'delivery')->handler_user_id);
        $event = $this->onlyEvent($deal, 'stage.released');
        $this->assertPayload(['from_user_id' => $ana->id, 'to_user_id' => null], $event);
    }

    public function test_ac347_only_the_head_reassigns_and_only_to_eligible_staff(): void
    {
        $head = $this->stageHead('delivery');
        $ana = $this->employee('delivery');
        $ben = $this->employee('delivery');
        $carl = $this->employee('delivery', 'Carl Unassigned', assigned: false);
        $dina = $this->employee('inventory', 'Dina Inventory');
        $deal = $this->deal(['delivery' => 'in_progress']);
        $this->setHandler($ana, $deal, 'delivery', $ana->id)->assertOk();

        $this->setHandler($head, $deal, 'delivery', $ben->id)
            ->assertOk()
            ->assertJsonPath('data.handler.id', $ben->id);
        $event = $this->onlyEvent($deal, 'stage.reassigned');
        $this->assertSame($head->id, $event->actor_user_id);
        $this->assertPayload(['from_user_id' => $ana->id, 'to_user_id' => $ben->id], $event);

        $before = StageEvent::query()->count();
        $this->setHandler($head, $deal, 'delivery', $carl->id)
            ->assertStatus(422)
            ->assertJsonPath('message', 'Carl Unassigned is not assigned to Delivery.');
        $this->setHandler($head, $deal, 'delivery', $dina->id)
            ->assertStatus(422)
            ->assertJsonPath('message', 'Dina Inventory is not assigned to Delivery.');
        $this->setHandler($ben, $deal, 'delivery', $ana->id)->assertForbidden();

        $this->assertSame($before, StageEvent::query()->count());
        $this->assertSame($ben->id, $this->stageRow($deal, 'delivery')->handler_user_id);
    }

    public function test_ac348_the_head_takes_over_a_claimed_deal_and_releases_it(): void
    {
        $head = $this->stageHead('delivery');
        $ana = $this->employee('delivery');
        $deal = $this->deal(['delivery' => 'in_progress']);
        $this->setHandler($ana, $deal, 'delivery', $ana->id)->assertOk();

        $this->setHandler($head, $deal, 'delivery', $head->id)
            ->assertOk()
            ->assertJsonPath('data.handler.id', $head->id);
        $this->assertPayload(
            ['from_user_id' => $ana->id, 'to_user_id' => $head->id],
            $this->onlyEvent($deal, 'stage.reassigned'),
        );

        $this->setHandler($head, $deal, 'delivery', null)->assertOk();
        $this->assertNull($this->stageRow($deal, 'delivery')->handler_user_id);
        $this->onlyEvent($deal, 'stage.released');
    }

    public function test_ac349_users_who_cannot_work_the_stage_cannot_claim(): void
    {
        $deal = $this->deal(['delivery' => 'in_progress']);
        $inventory = $this->employee('inventory');
        $unassigned = $this->employee('delivery', assigned: false);
        $admin = User::factory()->create([
            'role_id' => Role::where('role_name', 'super_admin')->value('role_id'),
            'status' => 'active',
        ]);
        $sales = $this->employee('lead_crm', assigned: false);

        foreach ([$inventory, $unassigned, $admin, $sales] as $user) {
            $this->setHandler($user, $deal, 'delivery', $user->id)->assertForbidden();
        }

        $this->assertNull($this->stageRow($deal, 'delivery')->handler_user_id);
        $this->assertSame(0, StageEvent::query()->count());
    }

    public function test_ac350_a_stage_that_is_not_open_cannot_change_hands(): void
    {
        $ana = $this->employee('delivery');
        $closed = [
            $this->deal(['delivery' => 'not_started']),
            $this->deal(['delivery' => 'done']),
            $this->deal(['delivery' => 'not_required']),
            $this->deal(['delivery' => 'in_progress'], status: 'cancelled'),
        ];

        foreach ($closed as $deal) {
            $this->setHandler($ana, $deal, 'delivery', $ana->id)
                ->assertStatus(409)
                ->assertJsonPath('message', 'This stage can change hands only while it is open.');
        }

        $open = $this->deal(['delivery' => 'in_progress']);
        $this->setHandler($ana, $open, 'lead_crm', $ana->id)->assertNotFound();
        $this->setHandler($ana, $open, 'nope', $ana->id)->assertNotFound();
        $this->actingAs($ana, 'sanctum')
            ->putJson('/api/v1/order-tracking/deals/999999/stages/delivery/handler', ['user_id' => $ana->id])
            ->assertNotFound();

        $this->assertSame(0, StageEvent::query()->count());
        $this->assertSame(0, DealStage::query()->whereNotNull('handler_user_id')->count());
    }

    public function test_ac350_open_statuses_can_be_claimed(): void
    {
        $ana = $this->employee('delivery');

        foreach (['in_progress', 'partial', 'returned', 'ready'] as $status) {
            $this->setHandler($ana, $this->deal(['delivery' => $status]), 'delivery', $ana->id)->assertOk();
        }
    }

    public function test_ac351_setting_the_current_value_again_changes_nothing(): void
    {
        $ana = $this->employee('delivery');
        $mine = $this->deal(['delivery' => 'in_progress']);
        $unclaimed = $this->deal(['delivery' => 'in_progress']);
        $this->setHandler($ana, $mine, 'delivery', $ana->id)->assertOk();
        $before = StageEvent::query()->count();

        $this->setHandler($ana, $mine, 'delivery', $ana->id)->assertOk()->assertJsonPath('data.handler.id', $ana->id);
        $this->setHandler($ana, $unclaimed, 'delivery', null)->assertOk()->assertJsonPath('data.handler', null);

        $this->assertSame($before, StageEvent::query()->count());
    }

    public function test_ac352_an_invalid_body_is_a_validation_error(): void
    {
        $ana = $this->employee('delivery');
        $deal = $this->deal(['delivery' => 'in_progress']);
        $url = "/api/v1/order-tracking/deals/{$deal->deal_id}/stages/delivery/handler";

        foreach ([[], ['user_id' => 'abc'], ['user_id' => 999999]] as $body) {
            $this->actingAs($ana, 'sanctum')->putJson($url, $body)
                ->assertStatus(422)
                ->assertJsonValidationErrors('user_id');
        }

        $this->assertSame(0, StageEvent::query()->count());
    }

    public function test_unauthenticated_request_is_refused(): void
    {
        $deal = $this->deal(['delivery' => 'in_progress']);
        $this->app['auth']->forgetGuards();

        $this->putJson("/api/v1/order-tracking/deals/{$deal->deal_id}/stages/delivery/handler", ['user_id' => null])
            ->assertUnauthorized();
    }

    public function test_ac353_unassigning_an_employee_releases_their_open_deals(): void
    {
        $head = $this->stageHead('delivery');
        $ana = $this->employee('delivery');
        $open = $this->deal(['delivery' => 'in_progress']);
        $done = $this->deal(['delivery' => 'done']);
        $this->setHandler($ana, $open, 'delivery', $ana->id)->assertOk();
        $done->stages()->where('stage', 'delivery')->update(['handler_user_id' => $ana->id]);

        $this->actingAs($head, 'sanctum')
            ->putJson("/api/v1/order-tracking/stage-assignments/{$ana->id}", ['assigned' => false])
            ->assertOk();

        $this->assertNull($this->stageRow($open, 'delivery')->handler_user_id);
        $this->assertSame($ana->id, $this->stageRow($done, 'delivery')->handler_user_id);
        $event = $this->onlyEvent($open, 'stage.released');
        $this->assertSame($head->id, $event->actor_user_id);
        $this->assertPayload(['from_user_id' => $ana->id, 'to_user_id' => null, 'reason' => 'unassigned'], $event);
    }

    public function test_ac354_a_department_change_releases_open_deals(): void
    {
        $admin = User::factory()->create([
            'role_id' => Role::where('role_name', 'super_admin')->value('role_id'),
            'status' => 'active',
        ]);
        $ana = $this->employee('delivery');
        $deal = $this->deal(['delivery' => 'in_progress']);
        $this->setHandler($ana, $deal, 'delivery', $ana->id)->assertOk();
        $inventory = $this->department('inventory');

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/users/{$ana->id}", [
                'name' => $ana->name,
                'email' => $ana->email,
                'department_id' => $inventory->department_id,
            ])
            ->assertOk();

        $this->assertNull($this->stageRow($deal, 'delivery')->handler_user_id);
        $this->assertSame('unassigned', $this->onlyEvent($deal, 'stage.released')->payload['reason']);
    }

    public function test_ac355_deal_reads_show_handlers_and_handler_events(): void
    {
        $head = $this->stageHead('accounting');
        $ana = $this->employee('accounting', 'Ana Cruz');
        $ben = $this->employee('accounting', 'Ben Reyes');
        $deal = $this->deal(['accounting' => 'in_progress']);
        $this->setHandler($ana, $deal, 'accounting', $ana->id)->assertOk();
        $this->setHandler($ana, $deal, 'accounting', null)->assertOk();
        $this->setHandler($head, $deal, 'accounting', $ben->id)->assertOk();

        $show = $this->actingAs($head, 'sanctum')->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}")->assertOk();
        $stages = collect($show->json('data.stages'))->keyBy('stage');
        $this->assertSame(['id' => $ben->id, 'name' => 'Ben Reyes'], $stages['accounting']['handler']);
        $this->assertNull($stages['delivery']['handler']);
        $this->assertSame(['stage', 'status', 'started_at', 'completed_at', 'handler'], array_keys($stages['accounting']));

        $list = $this->actingAs($head, 'sanctum')->getJson('/api/v1/order-tracking/deals')->assertOk();
        $listStages = collect($list->json('data.0.stages'))->keyBy('stage');
        $this->assertSame(['id' => $ben->id, 'name' => 'Ben Reyes'], $listStages['accounting']['handler']);

        $timeline = $this->actingAs($head, 'sanctum')->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/timeline")->assertOk();
        $this->assertSame(['id' => $ben->id, 'name' => 'Ben Reyes'], collect($timeline->json('data.stages'))->firstWhere('stage', 'accounting')['handler']);
        $events = collect($timeline->json('data.timeline'))
            ->whereIn('type', ['stage.claimed', 'stage.released', 'stage.reassigned'])
            ->values();
        $this->assertSame(['stage.claimed', 'stage.released', 'stage.reassigned'], $events->pluck('type')->all());
        $this->assertSame('Ana Cruz', $events[0]['to_user_name']);
        $this->assertNull($events[0]['from_user_name']);
        $this->assertSame('Ana Cruz', $events[1]['from_user_name']);
        $this->assertNull($events[1]['to_user_name']);
        $this->assertSame($ben->id, $events[2]['to_user_id']);
        $this->assertSame('Ben Reyes', $events[2]['to_user_name']);
        $this->assertNull($events[2]['reason']);
    }

    public function test_ac356_deals_list_filters_by_handler(): void
    {
        $ana = $this->employee('delivery');
        $ben = $this->employee('delivery');
        $mine = $this->deal(['delivery' => 'in_progress']);
        $unclaimed = $this->deal(['delivery' => 'in_progress']);
        $theirs = $this->deal(['delivery' => 'in_progress']);
        $ready = $this->deal(['delivery' => 'ready']);
        $this->setHandler($ana, $mine, 'delivery', $ana->id)->assertOk();
        $this->setHandler($ben, $theirs, 'delivery', $ben->id)->assertOk();
        $this->setHandler($ana, $ready, 'delivery', $ana->id)->assertOk();

        $ids = fn (string $query): array => array_column(
            $this->actingAs($ana, 'sanctum')->getJson('/api/v1/order-tracking/deals?'.$query)->assertOk()->json('data'),
            'id',
        );

        $this->assertSame([$mine->deal_id], $ids('stage=delivery&handled_by=me'));
        $this->assertSame([$unclaimed->deal_id], $ids('stage=delivery&handled_by=none'));
        $this->actingAs($ana, 'sanctum')->getJson('/api/v1/order-tracking/deals?handled_by=me')
            ->assertStatus(422)->assertJsonValidationErrors('handled_by');
        $this->actingAs($ana, 'sanctum')->getJson('/api/v1/order-tracking/deals?stage=lead_crm&handled_by=none')
            ->assertStatus(422)->assertJsonValidationErrors('handled_by');
        $this->actingAs($ana, 'sanctum')->getJson('/api/v1/order-tracking/deals?stage=delivery&handled_by=them')
            ->assertStatus(422)->assertJsonValidationErrors('handled_by');
    }

    public function test_ac357_my_stages_still_flags_the_stage_before_any_claim(): void
    {
        $ana = $this->employee('delivery');

        $this->actingAs($ana, 'sanctum')->getJson('/api/v1/order-tracking/my-stages')
            ->assertOk()
            ->assertJsonPath('data', [[
                'stage' => 'delivery',
                'can_act' => true,
                'can_approve' => false,
                'can_move' => false,
            ]]);
    }

    public function test_ac358_employee_dashboard_splits_their_deals_from_unclaimed_ones(): void
    {
        $ana = $this->employee('delivery', 'Ana Cruz');
        $ben = $this->employee('delivery');
        $mine = $this->deal(['delivery' => 'in_progress'], startedDaysAgo: 3);
        $theirs = $this->deal(['delivery' => 'in_progress'], startedDaysAgo: 5);
        $unclaimed = $this->deal(['delivery' => 'in_progress'], startedDaysAgo: 1);
        $this->setHandler($ana, $mine, 'delivery', $ana->id)->assertOk();
        $this->setHandler($ben, $theirs, 'delivery', $ben->id)->assertOk();

        $response = $this->actingAs($ana, 'sanctum')->getJson('/api/v1/order-tracking/dashboard')->assertOk();

        $kpis = collect($response->json('kpis'))->keyBy('key');
        $this->assertSame(['mine', 'unclaimed', 'done', 'mentions'], $kpis->keys()->all());
        $this->assertSame('Your deals', $kpis['mine']['label']);
        $this->assertSame(1, $kpis['mine']['value']);
        $this->assertTrue($kpis['mine']['alert']);
        $this->assertSame('Waiting for someone to claim', $kpis['unclaimed']['label']);
        $this->assertSame(1, $kpis['unclaimed']['value']);
        $this->assertFalse($kpis['unclaimed']['alert']);
        $this->assertSame(0, $kpis['done']['value'], 'Claiming is not work.');

        $rows = $response->json('needs_action');
        $this->assertSame([$mine->deal_id, $unclaimed->deal_id], array_column($rows, 'deal_id'));
        $this->assertSame('Ana Cruz', $rows[0]['handler_name']);
        $this->assertSame($ana->id, $rows[0]['handler_user_id']);
        $this->assertNull($rows[1]['handler_name']);
        $this->assertNull($response->json('workload'));
    }

    public function test_ac359_head_dashboard_shows_who_is_handling_what(): void
    {
        $head = $this->stageHead('delivery');
        $head->forceFill(['name' => 'Zed Head'])->save();
        $ana = $this->employee('delivery', 'Ana Cruz');
        $this->employee('delivery', 'Ben Reyes');
        foreach (range(1, 2) as $i) {
            $this->setHandler($ana, $this->deal(['delivery' => 'in_progress']), 'delivery', $ana->id)->assertOk();
        }
        $this->setHandler($head, $this->deal(['delivery' => 'in_progress']), 'delivery', $head->id)->assertOk();
        $this->deal(['delivery' => 'in_progress']);
        $this->setHandler($ana, $this->deal(['delivery' => 'ready']), 'delivery', $ana->id)->assertOk();

        $response = $this->actingAs($head, 'sanctum')->getJson('/api/v1/order-tracking/dashboard')->assertOk();

        $this->assertSame(1, $response->json('workload.unclaimed'));
        $this->assertSame([
            ['user_id' => $ana->id, 'name' => 'Ana Cruz', 'open' => 2],
            ['user_id' => User::where('name', 'Ben Reyes')->value('id'), 'name' => 'Ben Reyes', 'open' => 0],
            ['user_id' => $head->id, 'name' => 'Zed Head', 'open' => 1],
        ], $response->json('workload.people'));
        $this->assertArrayHasKey('handler_name', $response->json('needs_action.0'));
    }

    public function test_ac360_a_returned_or_moved_deal_keeps_its_handler_record(): void
    {
        $head = $this->stageHead('accounting');
        $ana = $this->employee('accounting');
        $deal = $this->deal(['accounting' => 'in_progress']);
        $this->setHandler($ana, $deal, 'accounting', $ana->id)->assertOk();

        $this->actingAs($head, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/accounting/return", ['reason' => 'Check the client.'])
            ->assertOk();
        $this->assertSame($ana->id, $this->stageRow($deal, 'accounting')->handler_user_id);

        $deal->stages()->where('stage', 'accounting')->update(['status' => 'ready']);
        $this->actingAs($head, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/stages/accounting/move")
            ->assertOk();

        $this->assertSame($ana->id, $this->stageRow($deal, 'accounting')->handler_user_id);
        $this->assertNull($this->stageRow($deal, 'purchasing')->handler_user_id);
        $this->assertSame('in_progress', $this->stageRow($deal, 'purchasing')->status);
    }

    public function test_concurrent_style_claims_leave_one_handler(): void
    {
        $ana = $this->employee('delivery');
        $ben = $this->employee('delivery');
        $deal = $this->deal(['delivery' => 'in_progress']);

        $first = $this->setHandler($ana, $deal, 'delivery', $ana->id)->status();
        $second = $this->setHandler($ben, $deal, 'delivery', $ben->id)->status();

        $this->assertSame([200, 409], [$first, $second]);
        $this->assertSame(1, StageEvent::query()->where('event_type', 'stage.claimed')->count());
    }

    private function setHandler(User $actor, Deal $deal, string $stage, ?int $userId): TestResponse
    {
        return $this->actingAs($actor, 'sanctum')
            ->putJson("/api/v1/order-tracking/deals/{$deal->deal_id}/stages/{$stage}/handler", ['user_id' => $userId]);
    }

    private function unpaidDeals(User $actor, Deal $deal): TestResponse
    {
        return $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/accounting/unpaid-deals");
    }

    private function stageRow(Deal $deal, string $stage): DealStage
    {
        return DealStage::query()->where('deal_id', $deal->deal_id)->where('stage', $stage)->firstOrFail();
    }

    private function onlyEvent(Deal $deal, string $type): StageEvent
    {
        $events = StageEvent::query()->where('deal_id', $deal->deal_id)->where('event_type', $type)->get();
        $this->assertCount(1, $events, "Expected one {$type} event.");

        return $events->first();
    }

    /** MySQL JSON columns reorder object keys, so the payload is compared by key, not by order. */
    private function assertPayload(array $expected, StageEvent $event): void
    {
        $actual = $event->payload;
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    private function department(string $stage): Department
    {
        return Department::query()->firstOrCreate(
            ['stage' => $stage],
            ['department_name' => ucfirst($stage).' Department', 'department_status' => 'active'],
        );
    }

    private function employee(string $stage, ?string $name = null, bool $assigned = true): User
    {
        $user = User::factory()->create(array_filter([
            'name' => $name,
            'role_id' => Role::where('role_name', 'employee')->value('role_id'),
            'department_id' => $this->department($stage)->department_id,
            'status' => 'active',
        ]));
        if ($assigned) {
            StageAssignment::create(['user_id' => $user->id, 'stage' => $stage]);
        }

        return $user;
    }

    /**
     * @param  array<string, string>  $statuses  stages not listed are not_started; lead_crm is done
     */
    private function deal(array $statuses, int $startedDaysAgo = 0, string $status = 'active'): Deal
    {
        $deal = Deal::create([
            'deal_number' => 'Handler Deal '.uniqid(),
            'bitrix_client_ref' => 'handler-client-'.uniqid(),
            'client_name' => 'Handler Client',
            'status' => $status,
            'imported_at' => now()->subDays(20),
        ]);

        $deal->stages()->createMany(array_map(
            fn (string $key): array => [
                'stage' => $key,
                'status' => $statuses[$key] ?? ($key === 'lead_crm' ? 'done' : 'not_started'),
                'started_at' => isset($statuses[$key]) ? now()->subDays($startedDaysAgo) : null,
            ],
            self::STAGES,
        ));

        return $deal;
    }
}
