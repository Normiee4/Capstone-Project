<?php

namespace Tests\Feature\OrderTracking;

use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\StageAssignment;
use App\Models\OrderTracking\StageEvent;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Action;
use Database\Seeders\OrderTrackingLookupSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class AccountingReturnTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);
    }

    public function test_ac50_authenticated_user_without_accounting_approval_permission_returns_403(): void
    {
        $deal = $this->deal();
        $employee = $this->actor('employee');

        $this->actingAs($employee, 'sanctum')
            ->postJson($this->returnUrl($deal), ['reason' => 'Needs correction'])
            ->assertForbidden();

        $this->assertSame('in_progress', $deal->stages()->where('stage', 'accounting')->value('status'));
        $this->assertSame(0, $this->eventCount($deal, 'review.returned'));
    }

    public function test_ac51_unauthenticated_return_returns_401(): void
    {
        $deal = $this->deal();

        $this->postJson($this->returnUrl($deal), ['reason' => 'Needs correction'])
            ->assertUnauthorized();

        $this->assertSame('in_progress', $deal->stages()->where('stage', 'accounting')->value('status'));
        $this->assertSame(0, $this->eventCount($deal, 'review.returned'));
    }

    public function test_ac52_missing_invalid_or_too_long_reason_returns_422(): void
    {
        $approver = $this->actor('super_admin');

        foreach ([[], ['reason' => null], ['reason' => 123], ['reason' => str_repeat('x', 1001)]] as $payload) {
            $deal = $this->deal();
            $beforeStages = $this->stageSnapshot($deal);
            $beforeEvents = $this->eventSnapshot($deal);

            $this->actingAs($approver, 'sanctum')
                ->postJson($this->returnUrl($deal), $payload)
                ->assertUnprocessable();

            $this->assertEquals($beforeStages, $this->stageSnapshot($deal));
            $this->assertEquals($beforeEvents, $this->eventSnapshot($deal));
        }
    }

    public function test_ac53_return_with_existing_review_updates_review_stage_and_history(): void
    {
        $approver = $this->actor('super_admin');
        $deal = $this->deal();
        $review = $this->review($deal, validatedBy: $approver->id);
        $deal->stages()->where('stage', 'purchasing')->update(['status' => 'not_started']);

        $response = $this->actingAs($approver, 'sanctum')
            ->postJson($this->returnUrl($deal), ['reason' => 'Correct the payment profile'])
            ->assertOk()
            ->assertJsonStructure([
                'deal_id',
                'stage',
                'status',
                'reason',
                'returned_by',
                'returned_at',
            ])
            ->assertJsonPath('deal_id', $deal->deal_id)
            ->assertJsonPath('stage', 'accounting')
            ->assertJsonPath('status', 'returned')
            ->assertJsonPath('reason', 'Correct the payment profile')
            ->assertJsonPath('returned_by', $approver->id);

        $this->assertSame(
            ['deal_id', 'stage', 'status', 'reason', 'returned_by', 'returned_at'],
            array_keys($response->json()),
        );
        $this->assertNotEmpty($response->json('returned_at'));

        $this->assertSame('returned', $deal->stages()->where('stage', 'accounting')->value('status'));
        $this->assertDatabaseHas('deal_reviews', [
            'deal_review_id' => $review->deal_review_id,
            'return_reason' => 'Correct the payment profile',
            'validated_by' => null,
            'validated_at' => null,
        ]);

        $event = StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('event_type', 'review.returned')
            ->sole();

        $this->assertSame('accounting', $event->stage);
        $this->assertSame($approver->id, $event->actor_user_id);
        $this->assertSame([
            'reason' => 'Correct the payment profile',
            'deal_review_id' => $review->deal_review_id,
        ], $event->payload);
    }

    public function test_ac54_return_without_existing_review_never_creates_one(): void
    {
        $approver = $this->actor('super_admin');
        $deal = $this->deal();

        $this->actingAs($approver, 'sanctum')
            ->postJson($this->returnUrl($deal), ['reason' => 'Needs another review'])
            ->assertOk()
            ->assertJsonPath('deal_id', $deal->deal_id)
            ->assertJsonPath('stage', 'accounting')
            ->assertJsonPath('status', 'returned')
            ->assertJsonPath('reason', 'Needs another review')
            ->assertJsonPath('returned_by', $approver->id);

        $this->assertSame('returned', $deal->stages()->where('stage', 'accounting')->value('status'));
        $this->assertFalse(DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->exists());

        $event = StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('event_type', 'review.returned')
            ->sole();
        $this->assertSame([
            'reason' => 'Needs another review',
            'deal_review_id' => null,
        ], $event->payload);
    }

    public function test_ac55_returning_approved_accounting_returns_409_without_changes(): void
    {
        $approver = $this->actor('super_admin');
        $deal = $this->deal('done');
        $review = $this->review($deal, validatedBy: $approver->id, approvedBy: $approver->id);
        $deal->stages()->where('stage', 'purchasing')->update(['status' => 'in_progress']);
        $beforeReview = DB::table('deal_reviews')->where('deal_review_id', $review->deal_review_id)->first();
        $beforeStages = $this->stageSnapshot($deal);
        $beforeEvents = $this->eventSnapshot($deal);

        $this->actingAs($approver, 'sanctum')
            ->postJson($this->returnUrl($deal), ['reason' => 'Too late'])
            ->assertStatus(409);

        $this->assertEquals(
            $beforeReview,
            DB::table('deal_reviews')->where('deal_review_id', $review->deal_review_id)->first(),
        );
        $this->assertEquals($beforeStages, $this->stageSnapshot($deal));
        $this->assertEquals($beforeEvents, $this->eventSnapshot($deal));
    }

    public function test_ac56_repeat_return_returns_409_without_changes(): void
    {
        $approver = $this->actor('super_admin');
        $deal = $this->deal('returned');
        $beforeStages = $this->stageSnapshot($deal);
        $beforeEvents = $this->eventSnapshot($deal);

        $this->actingAs($approver, 'sanctum')
            ->postJson($this->returnUrl($deal), ['reason' => 'Return again'])
            ->assertStatus(409);

        $this->assertEquals($beforeStages, $this->stageSnapshot($deal));
        $this->assertEquals($beforeEvents, $this->eventSnapshot($deal));
    }

    public function test_ac57_return_leaves_purchasing_status_and_fields_unchanged(): void
    {
        $approver = $this->actor('super_admin');
        $deal = $this->deal();
        $deal->stages()->where('stage', 'purchasing')->update([
            'status' => 'in_progress',
            'started_at' => now(),
        ]);
        $beforePurchasing = DB::table('deal_stages')
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'purchasing')
            ->first();

        $this->actingAs($approver, 'sanctum')
            ->postJson($this->returnUrl($deal), ['reason' => 'Accounting correction'])
            ->assertOk();

        $afterPurchasing = DB::table('deal_stages')
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'purchasing')
            ->first();
        $this->assertEquals($beforePurchasing, $afterPurchasing);
    }

    public function test_ac58_tracking_action_completed_dispatches_once_after_commit(): void
    {
        $approver = $this->actor('super_admin');
        $deal = $this->deal();
        $dispatchCount = 0;
        $transactionLevel = null;
        $eventPayload = null;
        $baselineLevel = DB::transactionLevel();

        Event::listen(TrackingActionCompleted::class, function (TrackingActionCompleted $event) use (&$dispatchCount, &$transactionLevel, &$eventPayload): void {
            $dispatchCount++;
            $transactionLevel = DB::transactionLevel();
            $eventPayload = [
                'deal_id' => $event->deal?->deal_id,
                'stage' => $event->stage,
                'actor_id' => $event->actor?->id,
                'event_type' => $event->eventType,
                'payload' => $event->payload,
            ];
        });

        $this->actingAs($approver, 'sanctum')
            ->postJson($this->returnUrl($deal), ['reason' => 'After-commit event'])
            ->assertOk();

        $this->assertSame(1, $dispatchCount);
        $this->assertSame($baselineLevel, $transactionLevel);
        $this->assertSame($deal->deal_id, $eventPayload['deal_id']);
        $this->assertSame('accounting', $eventPayload['stage']);
        $this->assertSame($approver->id, $eventPayload['actor_id']);
        $this->assertSame('review.returned', $eventPayload['event_type']);
        $this->assertSame([
            'reason' => 'After-commit event',
            'deal_review_id' => null,
        ], $eventPayload['payload']);
    }

    public function test_ac59_successful_validate_on_returned_stage_revalidates_and_clears_return_reason(): void
    {
        $validator = $this->actor('super_admin');
        $deal = $this->deal('returned');
        $deal->items()->create([
            'product_name' => 'Synthetic accounting test item',
            'quantity' => 1,
            'unit_price' => '112.00',
        ]);
        $review = $this->review($deal, validatedBy: $validator->id);
        DB::table('deal_reviews')
            ->where('deal_review_id', $review->deal_review_id)
            ->update([
                'return_reason' => 'Fix this profile',
                'validated_by' => null,
                'validated_at' => null,
            ]);

        $this->actingAs($validator, 'sanctum')
            ->postJson($this->validateUrl($deal), $this->selections())
            ->assertOk()
            ->assertJsonPath('review.validated_by', $validator->id);

        $this->assertSame('in_progress', $deal->stages()->where('stage', 'accounting')->value('status'));
        $this->assertDatabaseHas('deal_reviews', [
            'deal_review_id' => $review->deal_review_id,
            'return_reason' => null,
            'validated_by' => $validator->id,
        ]);
    }

    public function test_ac60_blocking_validate_on_returned_stage_leaves_it_returned_and_review_unchanged(): void
    {
        $validator = $this->actor('super_admin');
        $deal = $this->deal('returned');
        $deal->items()->create([
            'product_name' => 'Synthetic accounting test item',
            'quantity' => 1,
            'unit_price' => '112.00',
        ]);
        $review = $this->review($deal);
        DB::table('deal_reviews')
            ->where('deal_review_id', $review->deal_review_id)
            ->update(['return_reason' => 'Fix payment mode']);
        $beforeReview = DB::table('deal_reviews')->where('deal_review_id', $review->deal_review_id)->first();

        $selections = $this->selections();
        $selections['payment_mode_id'] = null;

        $this->actingAs($validator, 'sanctum')
            ->postJson($this->validateUrl($deal), $selections)
            ->assertUnprocessable()
            ->assertJsonFragment(['check_name' => 'PaymentMode']);

        $this->assertSame('returned', $deal->stages()->where('stage', 'accounting')->value('status'));
        $this->assertEquals(
            $beforeReview,
            DB::table('deal_reviews')->where('deal_review_id', $review->deal_review_id)->first(),
        );
    }

    public function test_ac61_approve_on_returned_stage_before_revalidation_returns_422(): void
    {
        $approver = $this->actor('super_admin');
        $deal = $this->deal('returned');
        $review = $this->review($deal);
        DB::table('deal_reviews')
            ->where('deal_review_id', $review->deal_review_id)
            ->update(['return_reason' => 'Revalidate first']);
        $beforeReview = DB::table('deal_reviews')->where('deal_review_id', $review->deal_review_id)->first();
        $beforeStages = $this->stageSnapshot($deal);
        $beforeEvents = $this->eventSnapshot($deal);

        $this->actingAs($approver, 'sanctum')
            ->postJson($this->approveUrl($deal))
            ->assertUnprocessable();

        $this->assertEquals(
            $beforeReview,
            DB::table('deal_reviews')->where('deal_review_id', $review->deal_review_id)->first(),
        );
        $this->assertEquals($beforeStages, $this->stageSnapshot($deal));
        $this->assertEquals($beforeEvents, $this->eventSnapshot($deal));
    }

    public function test_ac62_timeline_includes_review_returned_with_reason_and_nullable_review_id(): void
    {
        $viewer = $this->actor('super_admin');
        $deal = $this->deal();

        $this->actingAs($viewer, 'sanctum')
            ->postJson($this->returnUrl($deal), ['reason' => 'Timeline reason'])
            ->assertOk();

        $response = $this->actingAs($viewer, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/timeline")
            ->assertOk();

        $response->assertJsonFragment([
            'type' => 'review.returned',
            'reason' => 'Timeline reason',
            'deal_review_id' => null,
        ]);

        $otherTypes = collect($response->json('data.timeline'))
            ->filter(fn (array $event): bool => $event['type'] !== 'review.returned');
        foreach ($otherTypes as $event) {
            $this->assertArrayNotHasKey('reason', $event);
        }
    }

    public function test_ac63_reason_at_1000_characters_is_accepted_and_preserved(): void
    {
        $approver = $this->actor('super_admin');
        $deal = $this->deal();
        $reason = str_repeat('r', 1000);

        $this->actingAs($approver, 'sanctum')
            ->postJson($this->returnUrl($deal), ['reason' => $reason])
            ->assertOk()
            ->assertJsonPath('reason', $reason);

        $event = StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('event_type', 'review.returned')
            ->sole();
        $this->assertSame($reason, $event->payload['reason']);
    }

    public function test_ac64_user_authorized_for_another_deal_is_forbidden_from_target_return(): void
    {
        $employee = $this->actor('employee');
        StageAssignment::create([
            'user_id' => $employee->id,
            'stage' => 'purchasing',
        ]);
        $target = $this->deal();

        $this->actingAs($employee, 'sanctum')
            ->postJson($this->returnUrl($target), ['reason' => 'Wrong target'])
            ->assertForbidden();

        $this->assertSame('in_progress', $target->stages()->where('stage', 'accounting')->value('status'));
        $this->assertSame(0, $this->eventCount($target, 'review.returned'));
    }

    public function test_ac65_tracking_act_without_stage_approval_returns_403_and_unrevalidated_returned_approve_returns_422(): void
    {
        $employee = $this->actor('employee');
        StageAssignment::create([
            'user_id' => $employee->id,
            'stage' => 'accounting',
        ]);
        $employeeRole = Role::where('role_name', 'employee')->firstOrFail();
        Permission::where('role_id', $employeeRole->role_id)
            ->where('action', Action::TRACKING_STAGE_APPROVE)
            ->delete();
        $deal = $this->deal();

        $accountingStage = $deal->stages()->where('stage', 'accounting')->firstOrFail();
        $this->assertTrue($employee->hasAction(Action::TRACKING_ACT, $accountingStage));
        $this->assertFalse($employee->hasAction(Action::TRACKING_STAGE_APPROVE, $accountingStage));

        $this->actingAs($employee, 'sanctum')
            ->postJson($this->returnUrl($deal), ['reason' => 'Cannot return'])
            ->assertForbidden();

        $approver = $this->actor('super_admin');
        $deal->stages()->where('stage', 'accounting')->update(['status' => 'returned']);
        $this->review($deal);

        $this->actingAs($approver, 'sanctum')
            ->postJson($this->approveUrl($deal))
            ->assertUnprocessable();
    }

    public function test_ac53_return_history_write_failure_returns_500_and_rolls_back(): void
    {
        $approver = $this->actor('super_admin');
        $deal = $this->deal();
        $review = $this->review($deal, validatedBy: $approver->id);
        $beforeReview = DB::table('deal_reviews')->where('deal_review_id', $review->deal_review_id)->first();
        $beforeStages = $this->stageSnapshot($deal);
        $beforeEvents = $this->eventSnapshot($deal);

        Event::listen('eloquent.creating: '.StageEvent::class, function (StageEvent $event): void {
            if ($event->event_type === 'review.returned') {
                throw new RuntimeException('Simulated return history write failure.');
            }
        });

        try {
            $this->actingAs($approver, 'sanctum')
                ->postJson($this->returnUrl($deal), ['reason' => 'Atomic rollback'])
                ->assertStatus(500);
        } finally {
            Event::forget('eloquent.creating: '.StageEvent::class);
        }

        $this->assertEquals(
            $beforeReview,
            DB::table('deal_reviews')->where('deal_review_id', $review->deal_review_id)->first(),
        );
        $this->assertEquals($beforeStages, $this->stageSnapshot($deal));
        $this->assertEquals($beforeEvents, $this->eventSnapshot($deal));
    }

    private function actor(string $roleName): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $roleName)->value('role_id'),
            'status' => 'active',
        ]);
    }

    private function deal(string $accountingStatus = 'in_progress'): Deal
    {
        $deal = Deal::create([
            'deal_number' => 'Deal #'.uniqid(),
            'bitrix_client_ref' => 'client-test-'.uniqid(),
            'status' => 'active',
            'imported_at' => now(),
        ]);

        $deal->stages()->createMany([
            ['stage' => 'accounting', 'status' => $accountingStatus],
            ['stage' => 'purchasing', 'status' => 'not_started'],
        ]);

        return $deal;
    }

    private function review(
        Deal $deal,
        ?int $validatedBy = null,
        ?int $approvedBy = null,
    ): object {
        DB::table('deal_reviews')->insert([
            'deal_id' => $deal->deal_id,
            'payment_mode_id' => DB::table('payment_modes')->where('name', 'cash')->value('id'),
            'payment_term_id' => null,
            'vat_type_id' => DB::table('vat_types')->where('name', 'inclusive')->value('id'),
            'sale_category' => 'products',
            'is_government' => false,
            'withholding_2307_rate_id' => null,
            'subtotal' => '100.00',
            'vat_amount' => '10.71',
            'withholding_amount' => '0.89',
            'total' => '99.11',
            'validated_by' => $validatedBy,
            'validated_at' => $validatedBy === null ? null : now(),
            'approved_by' => $approvedBy,
            'approved_at' => $approvedBy === null ? null : now(),
            'return_reason' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->first();
    }

    private function selections(
        string $vatType = 'inclusive',
        string $saleCategory = 'products',
        bool $isGovernment = false,
    ): array {
        return [
            'payment_mode_id' => DB::table('payment_modes')->where('name', 'cash')->value('id'),
            'payment_term_id' => DB::table('payment_terms')
                ->where('name', '30 DAYS TERMS')
                ->where('type', 'client')
                ->value('id'),
            'vat_type_id' => DB::table('vat_types')->where('name', $vatType)->value('id'),
            'sale_category' => $saleCategory,
            'is_government' => $isGovernment,
        ];
    }

    private function validateUrl(Deal $deal): string
    {
        return "/api/v1/order-tracking/deals/{$deal->deal_id}/accounting/validate";
    }

    private function approveUrl(Deal $deal): string
    {
        return "/api/v1/order-tracking/deals/{$deal->deal_id}/accounting/approve";
    }

    private function returnUrl(Deal $deal): string
    {
        return "/api/v1/order-tracking/deals/{$deal->deal_id}/accounting/return";
    }

    private function stageSnapshot(Deal $deal): array
    {
        return DB::table('deal_stages')
            ->where('deal_id', $deal->deal_id)
            ->orderBy('deal_stage_id')
            ->get()
            ->toArray();
    }

    private function eventSnapshot(Deal $deal): array
    {
        return DB::table('stage_events')
            ->where('deal_id', $deal->deal_id)
            ->orderBy('event_id')
            ->get()
            ->toArray();
    }

    private function eventCount(Deal $deal, string $eventType): int
    {
        return StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('event_type', $eventType)
            ->count();
    }

}
