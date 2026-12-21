<?php

namespace Tests\Feature\OrderTracking;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\StageAssignment;
use App\Models\OrderTracking\StageEvent;
use App\Models\Role;
use App\Models\User;
use App\Support\Action;
use Database\Seeders\OrderTrackingLookupSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class AccountingApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);
    }

    public function test_approve_requires_authentication(): void
    {
        $this->postJson('/api/v1/order-tracking/deals/1/accounting/approve')
            ->assertUnauthorized();
    }

    public function test_ac33_approve_requires_stage_approval_permission_for_accounting(): void
    {
        $deal = $this->deal();
        $this->review($deal, validatedBy: $this->actor('super_admin')->id);
        $employee = $this->actor('employee');

        $this->actingAs($employee, 'sanctum')
            ->postJson($this->approveUrl($deal))
            ->assertForbidden();
    }

    public function test_employee_with_accounting_assignment_can_approve_a_validated_review_on_an_in_progress_accounting_stage(): void
    {
        $employee = $this->actor('employee');
        StageAssignment::create(['user_id' => $employee->id, 'stage' => 'accounting']);
        $deal = $this->deal();
        $accountingStage = $deal->stages()->where('stage', 'accounting')->firstOrFail();

        $this->assertTrue($employee->hasAction(Action::TRACKING_STAGE_APPROVE, $accountingStage));

        $this->review($deal, validatedBy: $employee->id);

        // Per-deal refusal for a user already assigned to Accounting is not specified (stage_assignments has no deal column); tracked as a PR note.
        $this->actingAs($employee, 'sanctum')
            ->postJson($this->approveUrl($deal))
            ->assertOk();
    }

    public function test_ac41_approve_of_a_never_validated_review_returns_422_without_changes(): void
    {
        $deal = $this->deal();
        $this->review($deal);
        $approver = $this->actor('super_admin');

        $this->actingAs($approver, 'sanctum')
            ->postJson($this->approveUrl($deal))
            ->assertUnprocessable();

        $this->assertNull(DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->value('approved_by'));
        $this->assertNull(DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->value('approved_at'));
        $this->assertSame('in_progress', $deal->stages()->where('stage', 'accounting')->value('status'));
        $this->assertSame('not_started', $deal->stages()->where('stage', 'purchasing')->value('status'));
        $this->assertSame(0, StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('event_type', 'review.approved')
            ->count());
    }

    public function test_ac41_approve_without_a_deal_review_returns_422_without_changes(): void
    {
        $approver = $this->actor('super_admin');
        $deal = $this->deal();
        $this->assertTrue(Schema::hasTable('deal_reviews'), 'The Accounting review table must be migrated.');
        $beforeStages = $this->stageSnapshot($deal);
        $beforeEvents = $this->eventSnapshot($deal);

        $this->actingAs($approver, 'sanctum')
            ->postJson($this->approveUrl($deal))
            ->assertUnprocessable();

        $this->assertFalse(DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->exists());
        $this->assertEquals($beforeStages, $this->stageSnapshot($deal));
        $this->assertEquals($beforeEvents, $this->eventSnapshot($deal));
    }

    public function test_ac08_approval_persists_response_stages_and_review_approved_event(): void
    {
        $approver = $this->actor('super_admin');
        $deal = $this->deal();
        $review = $this->review($deal, validatedBy: $approver->id);

        $response = $this->actingAs($approver, 'sanctum')
            ->postJson($this->approveUrl($deal))
            ->assertOk()
            ->assertJsonStructure([
                'deal_review_id',
                'deal_id',
                'approved_by',
                'approved_at',
                'stages' => ['accounting'],
            ])
            ->assertJsonPath('deal_review_id', $review->deal_review_id)
            ->assertJsonPath('deal_id', $deal->deal_id)
            ->assertJsonPath('approved_by', $approver->id)
            ->assertJsonPath('stages.accounting', 'ready');

        $this->assertSame(['accounting' => 'ready'], $response->json('stages'));
        $this->assertSame(
            ['deal_review_id', 'deal_id', 'approved_by', 'approved_at', 'stages'],
            array_keys($response->json()),
        );
        $this->assertNotEmpty($response->json('approved_at'));
        $this->assertDatabaseHas('deal_reviews', [
            'deal_review_id' => $review->deal_review_id,
            'approved_by' => $approver->id,
        ]);
        $this->assertNotNull(DB::table('deal_reviews')
            ->where('deal_review_id', $review->deal_review_id)
            ->value('approved_at'));
        $this->assertSame('ready', $deal->stages()->where('stage', 'accounting')->value('status'));
        $this->assertNull($deal->stages()->where('stage', 'accounting')->value('completed_at'));
        $this->assertSame('not_started', $deal->stages()->where('stage', 'purchasing')->value('status'));

        $event = StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('event_type', 'review.approved')
            ->sole();
        $this->assertSame('accounting', $event->stage);
        $this->assertSame($approver->id, $event->actor_user_id);
        $expectedPayload = [
            'deal_review_id' => $review->deal_review_id,
            'validated_by' => $approver->id,
            'approved_by' => $approver->id,
            'approved_at' => $event->payload['approved_at'],
            'service_only' => false,
        ];
        $actualPayload = $event->payload;
        ksort($expectedPayload);
        ksort($actualPayload);
        $this->assertSame($expectedPayload, $actualPayload);
        $this->assertSame($response->json('approved_at'), $event->payload['approved_at']);
    }

    public function test_ac42_repeat_approval_returns_409_without_changing_review_stages_or_history(): void
    {
        $approver = $this->actor('super_admin');
        $deal = $this->deal();
        $this->review($deal, validatedBy: $approver->id, approvedBy: $approver->id);
        $deal->stages()->where('stage', 'accounting')->update(['status' => 'done']);
        $deal->stages()->where('stage', 'purchasing')->update(['status' => 'in_progress']);
        $beforeReview = DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->first();
        $beforeStages = $deal->stages()->orderBy('stage')->pluck('status', 'stage')->all();
        $beforeEvents = StageEvent::query()->where('deal_id', $deal->deal_id)->count();

        $this->actingAs($approver, 'sanctum')
            ->postJson($this->approveUrl($deal))
            ->assertStatus(409);

        $this->assertEquals(
            $beforeReview,
            DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->first(),
        );
        $this->assertSame($beforeStages, $deal->stages()->orderBy('stage')->pluck('status', 'stage')->all());
        $this->assertSame($beforeEvents, StageEvent::query()->where('deal_id', $deal->deal_id)->count());
    }

    public function test_ac44_same_user_can_approve_a_review_they_validated(): void
    {
        $user = $this->actor('super_admin');
        $deal = $this->deal();
        $this->review($deal, validatedBy: $user->id);

        $this->actingAs($user, 'sanctum')
            ->postJson($this->approveUrl($deal))
            ->assertOk()
            ->assertJsonPath('approved_by', $user->id);

        $review = DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->first();
        $this->assertSame($user->id, $review->validated_by);
        $this->assertSame($user->id, $review->approved_by);
        $this->assertNotNull($review->validated_at);
        $this->assertNotNull($review->approved_at);
    }

    public function test_ac08_approval_write_failure_rolls_back_review_stages_and_event(): void
    {
        $approver = $this->actor('super_admin');
        $deal = $this->deal();
        $review = $this->review($deal, validatedBy: $approver->id);
        $beforeReview = DB::table('deal_reviews')->where('deal_review_id', $review->deal_review_id)->first();
        $beforeStages = $this->stageSnapshot($deal);
        $beforeEvents = $this->eventSnapshot($deal);

        Event::listen('eloquent.creating: '.StageEvent::class, function (StageEvent $event): void {
            if ($event->event_type === 'review.approved') {
                throw new RuntimeException('Simulated approval history write failure.');
            }
        });

        try {
            try {
                $this->withoutExceptionHandling();
                $this->actingAs($approver, 'sanctum')
                    ->postJson($this->approveUrl($deal));
                $this->fail('The simulated history failure should be raised.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Simulated approval history write failure.', $exception->getMessage());
            }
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

    public function test_ac08_deal_stage_update_failure_rolls_back_review_stages_and_events(): void
    {
        $approver = $this->actor('super_admin');
        $deal = $this->deal();
        $review = $this->review($deal, validatedBy: $approver->id);
        $beforeReview = DB::table('deal_reviews')->where('deal_review_id', $review->deal_review_id)->first();
        $beforeStages = $this->stageSnapshot($deal);
        $beforeEvents = $this->eventSnapshot($deal);

        $failed = false;
        DB::beforeExecuting(function (string $query, array $bindings) use (&$failed): void {
            if (! $failed && str_starts_with($query, 'update `deal_stages`') && in_array('ready', $bindings, true)) {
                $failed = true;

                throw new RuntimeException('Simulated DealStage update failure.');
            }
        });

        try {
            $this->withoutExceptionHandling();
            $this->actingAs($approver, 'sanctum')
                ->postJson($this->approveUrl($deal));
            $this->fail('The simulated DealStage update failure should be raised.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated DealStage update failure.', $exception->getMessage());
        }

        $this->assertEquals(
            $beforeReview,
            DB::table('deal_reviews')->where('deal_review_id', $review->deal_review_id)->first(),
        );
        $this->assertEquals($beforeStages, $this->stageSnapshot($deal));
        $this->assertEquals($beforeEvents, $this->eventSnapshot($deal));
    }

    public function test_ac200_service_only_approval_skips_to_invoicing_when_accounting_is_moved(): void
    {
        $approver = $this->actor('super_admin');
        $deal = $this->deal();
        $this->addLaterStages($deal);
        $this->review($deal, validatedBy: $approver->id);

        $response = $this->actingAs($approver, 'sanctum')
            ->postJson($this->approveUrl($deal), ['service_only' => true])
            ->assertOk();

        $this->assertSame(['accounting' => 'ready'], $response->json('stages'));
        foreach (['purchasing', 'inventory', 'technical', 'invoice'] as $stage) {
            $this->assertSame('not_started', $deal->stages()->where('stage', $stage)->value('status'));
        }

        $this->actingAs($approver, 'sanctum')
            ->postJson($this->moveUrl($deal))
            ->assertOk();

        $this->assertSame('done', $deal->stages()->where('stage', 'accounting')->value('status'));
        $stages = $deal->stages()->get()->keyBy('stage');
        foreach (['purchasing', 'inventory', 'technical'] as $stage) {
            $this->assertSame('not_required', $stages[$stage]->status);
            $this->assertNull($stages[$stage]->started_at);
            $this->assertNull($stages[$stage]->completed_at);
        }
        $this->assertSame('in_progress', $stages['invoice']->status);
        $this->assertNotNull($stages['invoice']->started_at);
        $this->assertTrue($deal->review()->sole()->service_only);
        $event = StageEvent::query()->where('event_type', 'review.approved')->sole();
        $this->assertTrue($event->payload['service_only']);
    }

    public function test_ac202_normal_approval_starts_purchasing_only_when_accounting_is_moved(): void
    {
        $approver = $this->actor('super_admin');

        foreach ([[], ['service_only' => false]] as $body) {
            $deal = $this->deal();
            $this->addLaterStages($deal);
            $this->review($deal, validatedBy: $approver->id);

            $response = $this->actingAs($approver, 'sanctum')
                ->postJson($this->approveUrl($deal), $body)
                ->assertOk();

            $this->assertSame(['accounting' => 'ready'], $response->json('stages'));
            $this->assertSame('not_started', $deal->stages()->where('stage', 'purchasing')->value('status'));

            $this->actingAs($approver, 'sanctum')
                ->postJson($this->moveUrl($deal))
                ->assertOk();

            $this->assertSame('in_progress', $deal->stages()->where('stage', 'purchasing')->value('status'));
            foreach (['inventory', 'technical', 'invoice'] as $stage) {
                $this->assertSame('not_started', $deal->stages()->where('stage', $stage)->value('status'));
            }
            $this->assertFalse($deal->review()->sole()->service_only);
        }
    }

    public function test_ac203_invalid_service_only_changes_nothing(): void
    {
        $approver = $this->actor('super_admin');
        $deal = $this->deal();
        $this->review($deal, validatedBy: $approver->id);
        $beforeStages = $this->stageSnapshot($deal);

        $this->actingAs($approver, 'sanctum')
            ->postJson($this->approveUrl($deal), ['service_only' => 'maybe'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('service_only');

        $this->assertEquals($beforeStages, $this->stageSnapshot($deal));
        $this->assertSame([], $this->eventSnapshot($deal));
    }

    private function addLaterStages(Deal $deal): void
    {
        $deal->stages()->createMany([
            ['stage' => 'inventory', 'status' => 'not_started'],
            ['stage' => 'technical', 'status' => 'not_started'],
            ['stage' => 'invoice', 'status' => 'not_started'],
        ]);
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
        $this->assertTrue(
            Schema::hasTable('deal_reviews'),
            'The Accounting review table must be migrated before approval fixtures can be created.',
        );

        DB::table('deal_reviews')->insert([
            'deal_id' => $deal->deal_id,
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

    private function approveUrl(Deal $deal): string
    {
        return "/api/v1/order-tracking/deals/{$deal->deal_id}/accounting/approve";
    }

    private function moveUrl(Deal $deal): string
    {
        return "/api/v1/order-tracking/deals/{$deal->deal_id}/stages/accounting/move";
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
}
