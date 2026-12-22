<?php

namespace Tests\Feature\OrderTracking;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\StageEvent;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\OrderTrackingLookupSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class AccountingValidationTest extends TestCase
{
    use CreatesStageHeads;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);
    }

    public function test_validate_requires_authentication(): void
    {
        $this->postJson('/api/v1/order-tracking/deals/1/accounting/validate')
            ->assertUnauthorized();
    }

    public function test_validate_requires_tracking_act_on_the_deals_accounting_stage(): void
    {
        $deal = $this->dealWithItem('112.00');
        $accountingStage = $deal->stages()->where('stage', 'accounting')->firstOrFail();
        $employee = $this->actor('employee');

        $this->assertFalse($employee->hasAction('tracking.act', $accountingStage));

        $this->actingAs($employee, 'sanctum')
            ->postJson($this->validateUrl($deal))
            ->assertForbidden();
    }

    public function test_validation_records_remarks_and_returns_the_review(): void
    {
        $validator = $this->stageHead('accounting');
        $deal = $this->dealWithItem('112.00');

        $response = $this->actingAs($validator, 'sanctum')
            ->postJson($this->validateUrl($deal), ['remarks' => 'Client is up to date', 'total' => '4.00'])
            ->assertOk()
            ->assertJsonPath('review.deal_id', $deal->deal_id)
            ->assertJsonPath('review.remarks', 'Client is up to date')
            ->assertJsonPath('review.service_only', false)
            ->assertJsonPath('review.validated_by', $validator->id)
            ->assertJsonPath('review.validated_by_name', $validator->name)
            ->assertJsonPath('review.approved_by_name', null)
            ->assertJsonPath('review.approved_by', null)
            ->assertJsonPath('review.held_at', null)
            ->assertJsonPath('warnings', []);

        $this->assertSame(['review', 'warnings'], array_keys($response->json()));
        $this->assertSame([
            'deal_review_id', 'deal_id', 'remarks', 'service_only',
            'validated_by', 'validated_by_name', 'validated_at',
            'approved_by', 'approved_by_name', 'approved_at',
            'hold_reason', 'held_by', 'held_by_name', 'held_at',
        ], array_keys($response->json('review')));
        $this->assertNotEmpty($response->json('review.validated_at'));
        $this->assertSame(1, DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->count());

        $event = StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('event_type', 'review.validated')
            ->sole();
        $this->assertSame('accounting', $event->stage);
        $this->assertSame($validator->id, $event->actor_user_id);
    }

    public function test_invalid_remarks_write_nothing(): void
    {
        $validator = $this->stageHead('accounting');
        $deal = $this->dealWithItem('112.00');

        foreach ([['not', 'text'], str_repeat('a', 1001)] as $remarks) {
            $this->actingAs($validator, 'sanctum')
                ->postJson($this->validateUrl($deal), ['remarks' => $remarks])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('remarks');
        }

        $this->assertSame(0, DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->count());
        $this->assertSame([], $this->eventSnapshot($deal));
    }

    public function test_ac38_blocking_check_returns_its_name_and_records_no_review(): void
    {
        $validator = $this->stageHead('accounting');
        $deal = $this->dealWithItem('112.00');
        $deal->items()->delete();

        $this->actingAs($validator, 'sanctum')
            ->postJson($this->validateUrl($deal))
            ->assertUnprocessable()
            ->assertJsonFragment(['check_name' => 'DealDetails']);

        $this->assertSame(0, DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->count());
        $this->assertDealDetailsCheckFailedEvent($deal, $validator);
    }

    public function test_ac39_revalidation_overwrites_the_single_review_with_latest_values(): void
    {
        $firstValidator = $this->stageHead('accounting');
        $secondValidator = $this->stageHead('accounting');
        $deal = $this->dealWithItem('112.00');

        $firstResponse = $this->actingAs($firstValidator, 'sanctum')
            ->postJson($this->validateUrl($deal), ['remarks' => 'First look'])
            ->assertOk();
        $firstValidatedAt = Carbon::parse($firstResponse->json('review.validated_at'));

        Carbon::setTestNow($firstValidatedAt->copy()->addSecond());
        try {
            $this->actingAs($secondValidator, 'sanctum')
                ->postJson($this->validateUrl($deal), ['remarks' => 'Second look'])
                ->assertOk()
                ->assertJsonPath('review.remarks', 'Second look')
                ->assertJsonPath('review.validated_by', $secondValidator->id);
        } finally {
            Carbon::setTestNow();
        }

        $review = DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->sole();
        $this->assertSame('Second look', $review->remarks);
        $this->assertSame($secondValidator->id, (int) $review->validated_by);
        $this->assertTrue(Carbon::parse($review->validated_at)->greaterThan($firstValidatedAt));
    }

    public function test_failed_revalidation_leaves_the_existing_review_unchanged(): void
    {
        $validator = $this->stageHead('accounting');
        $deal = $this->dealWithItem('112.00');

        $this->actingAs($validator, 'sanctum')
            ->postJson($this->validateUrl($deal))
            ->assertOk();
        $beforeReview = DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->first();

        $deal->items()->delete();
        $this->actingAs($validator, 'sanctum')
            ->postJson($this->validateUrl($deal))
            ->assertUnprocessable()
            ->assertJsonFragment(['check_name' => 'DealDetails']);

        $this->assertEquals(
            $beforeReview,
            DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->first(),
        );
        $this->assertDealDetailsCheckFailedEvent($deal, $validator);
    }

    public function test_ac40_validation_after_approval_returns_409_without_changes(): void
    {
        $validator = $this->stageHead('accounting');
        $deal = $this->dealWithItem('112.00');
        $this->approvedReview($deal, $validator->id);
        $deal->stages()->where('stage', 'accounting')->update(['status' => 'ready']);
        $beforeReview = DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->first();
        $beforeStages = $this->stageSnapshot($deal);
        $beforeEvents = $this->eventSnapshot($deal);

        $this->actingAs($validator, 'sanctum')
            ->postJson($this->validateUrl($deal))
            ->assertStatus(409);

        $this->assertEquals(
            $beforeReview,
            DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->first(),
        );
        $this->assertEquals($beforeStages, $this->stageSnapshot($deal));
        $this->assertEquals($beforeEvents, $this->eventSnapshot($deal));
    }

    public function test_ac44_same_user_can_validate_and_then_approve(): void
    {
        $user = $this->stageHead('accounting');
        $deal = $this->dealWithItem('112.00');

        $this->actingAs($user, 'sanctum')
            ->postJson($this->validateUrl($deal))
            ->assertOk();

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/accounting/approve")
            ->assertOk()
            ->assertJsonPath('approved_by', $user->id);

        $review = DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->first();
        $this->assertSame($user->id, (int) $review->validated_by);
        $this->assertSame($user->id, (int) $review->approved_by);
        $this->assertNotNull($review->validated_at);
        $this->assertNotNull($review->approved_at);
    }

    public function test_validation_event_write_failure_rolls_back_review_fields_and_events(): void
    {
        $validator = $this->stageHead('accounting');
        $deal = $this->dealWithItem('112.00');
        $beforeStages = $this->stageSnapshot($deal);
        $beforeEvents = $this->eventSnapshot($deal);
        $response = null;

        Event::listen('eloquent.creating: '.StageEvent::class, function (StageEvent $event): void {
            if ($event->event_type === 'review.validated') {
                throw new RuntimeException('Simulated validation history write failure.');
            }
        });

        try {
            try {
                $this->withoutExceptionHandling();
                $response = $this->actingAs($validator, 'sanctum')
                    ->postJson($this->validateUrl($deal));
                $response->assertOk();
                $this->fail('The simulated history failure should be raised.');
            } catch (NotFoundHttpException $exception) {
                $this->assertSame(404, $exception->getStatusCode());
                $this->fail('The Accounting validate route is missing.');
            } catch (RuntimeException $exception) {
                $this->assertSame(
                    'Simulated validation history write failure.',
                    $exception->getMessage(),
                );
            }
        } finally {
            Event::forget('eloquent.creating: '.StageEvent::class);
        }

        if ($response !== null) {
            $response->assertOk();
        }

        $this->assertSame(0, DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->count());
        $this->assertEquals($beforeStages, $this->stageSnapshot($deal));
        $this->assertEquals($beforeEvents, $this->eventSnapshot($deal));
    }

    private function assertDealDetailsCheckFailedEvent(Deal $deal, User $actor): void
    {
        $event = StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('event_type', 'check.failed')
            ->sole();

        $this->assertSame('accounting', $event->stage);
        $this->assertSame($actor->id, $event->actor_user_id);
        $this->assertSame('DealDetails', $event->payload['check_name']);
        $this->assertSame('At least one complete deal item is required.', $event->payload['reason']);
    }

    private function actor(string $roleName): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $roleName)->value('role_id'),
            'status' => 'active',
        ]);
    }

    private function dealWithItem(string $unitPrice): Deal
    {
        $deal = Deal::create([
            'deal_number' => 'Test deal '.uniqid(),
            'bitrix_client_ref' => 'test-client-ref-'.uniqid(),
            'status' => 'active',
            'imported_at' => now(),
        ]);

        $deal->stages()->createMany([
            ['stage' => 'accounting', 'status' => 'in_progress'],
            ['stage' => 'purchasing', 'status' => 'not_started'],
        ]);
        $deal->items()->create([
            'product_name' => 'Synthetic accounting test item',
            'quantity' => 1,
            'unit_price' => $unitPrice,
        ]);

        return $deal;
    }

    private function approvedReview(Deal $deal, int $userId): void
    {
        DB::table('deal_reviews')->insert([
            'deal_id' => $deal->deal_id,
            'validated_by' => $userId,
            'validated_at' => now(),
            'approved_by' => $userId,
            'approved_at' => now(),
            'return_reason' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function validateUrl(Deal $deal): string
    {
        return "/api/v1/order-tracking/deals/{$deal->deal_id}/accounting/validate";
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
