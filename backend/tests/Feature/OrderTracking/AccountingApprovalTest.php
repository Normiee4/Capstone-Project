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
use Illuminate\Database\QueryException;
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
                'stages' => ['accounting', 'purchasing'],
            ])
            ->assertJsonPath('deal_review_id', $review->deal_review_id)
            ->assertJsonPath('deal_id', $deal->deal_id)
            ->assertJsonPath('approved_by', $approver->id)
            ->assertJsonPath('stages.accounting', 'done')
            ->assertJsonPath('stages.purchasing', 'in_progress');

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
        $this->assertSame('done', $deal->stages()->where('stage', 'accounting')->value('status'));
        $this->assertSame('in_progress', $deal->stages()->where('stage', 'purchasing')->value('status'));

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
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('This rollback test uses a SQLite trigger to fail the stage update.');
        }

        $approver = $this->actor('super_admin');
        $deal = $this->deal();
        $review = $this->review($deal, validatedBy: $approver->id);
        $beforeReview = DB::table('deal_reviews')->where('deal_review_id', $review->deal_review_id)->first();
        $beforeStages = $this->stageSnapshot($deal);
        $beforeEvents = $this->eventSnapshot($deal);

        DB::statement(
            "CREATE TRIGGER fail_accounting_stage_completion
            BEFORE UPDATE OF status ON deal_stages
            WHEN OLD.deal_id = {$deal->deal_id}
                AND OLD.stage = 'accounting'
                AND NEW.status = 'done'
            BEGIN
                SELECT RAISE(ABORT, 'Simulated DealStage update failure.');
            END",
        );

        try {
            try {
                $this->withoutExceptionHandling();
                $this->actingAs($approver, 'sanctum')
                    ->postJson($this->approveUrl($deal));
                $this->fail('The simulated DealStage update failure should be raised.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString(
                    'Simulated DealStage update failure.',
                    $exception->getMessage(),
                );
            }
        } finally {
            DB::statement('DROP TRIGGER IF EXISTS fail_accounting_stage_completion');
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
        $this->assertTrue(
            Schema::hasTable('deal_reviews'),
            'The Accounting review table must be migrated before approval fixtures can be created.',
        );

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

    private function approveUrl(Deal $deal): string
    {
        return "/api/v1/order-tracking/deals/{$deal->deal_id}/accounting/approve";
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
