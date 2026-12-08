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
            ->postJson($this->validateUrl($deal), $this->selections())
            ->assertForbidden();
    }

    public function test_ac06_validation_calculates_vat_inclusive_product_amounts(): void
    {
        $this->assertCalculatedAmounts(
            '112.00',
            $this->selections('inclusive', 'products'),
            '112.00',
            '12.00',
            '1.00',
            '111.00',
        );
    }

    public function test_ac06_validation_calculates_vat_inclusive_service_amounts(): void
    {
        $this->assertCalculatedAmounts(
            '112.00',
            $this->selections('inclusive', 'services'),
            '112.00',
            '12.00',
            '2.00',
            '110.00',
        );
    }

    public function test_ac06_validation_calculates_zero_rated_non_government_amounts(): void
    {
        $this->assertCalculatedAmounts(
            '1000.00',
            $this->selections('zero-rated', 'products'),
            '1000.00',
            '0.00',
            '10.00',
            '990.00',
        );
    }

    public function test_ac06_validation_calculates_vat_inclusive_government_product_amounts(): void
    {
        $this->assertCalculatedAmounts(
            '112.00',
            $this->selections('inclusive', 'products', true),
            '112.00',
            '12.00',
            '6.00',
            '106.00',
        );
    }

    public function test_validation_persists_review_returns_warnings_and_ignores_client_amounts(): void
    {
        $validator = $this->actor('super_admin');
        $deal = $this->dealWithItem('112.00');
        $selections = $this->selections();
        $selections['subtotal'] = '1.00';
        $selections['vat_amount'] = '2.00';
        $selections['withholding_amount'] = '3.00';
        $selections['total'] = '4.00';

        $response = $this->actingAs($validator, 'sanctum')
            ->postJson($this->validateUrl($deal), $selections)
            ->assertOk()
            ->assertJsonStructure([
                'review' => [
                    'deal_review_id',
                    'deal_id',
                    'payment_mode_id',
                    'payment_term_id',
                    'vat_type_id',
                    'sale_category',
                    'is_government',
                    'withholding_2307_rate_id',
                    'subtotal',
                    'vat_amount',
                    'withholding_amount',
                    'total',
                    'validated_by',
                    'validated_at',
                    'approved_by',
                    'approved_at',
                ],
                'warnings' => [['code', 'message']],
            ])
            ->assertJsonFragment(['message' => 'payment-term check not enforced yet'])
            ->assertJsonPath('review.deal_id', $deal->deal_id)
            ->assertJsonPath('review.payment_mode_id', $selections['payment_mode_id'])
            ->assertJsonPath('review.payment_term_id', $selections['payment_term_id'])
            ->assertJsonPath('review.vat_type_id', $selections['vat_type_id'])
            ->assertJsonPath('review.sale_category', 'products')
            ->assertJsonPath('review.is_government', false)
            ->assertJsonPath('review.withholding_2307_rate_id', null)
            ->assertJsonPath('review.subtotal', '112.00')
            ->assertJsonPath('review.vat_amount', '12.00')
            ->assertJsonPath('review.withholding_amount', '1.00')
            ->assertJsonPath('review.total', '111.00')
            ->assertJsonPath('review.validated_by', $validator->id)
            ->assertJsonPath('review.approved_by', null)
            ->assertJsonPath('review.approved_at', null);

        $this->assertSame(['review', 'warnings'], array_keys($response->json()));
        $this->assertNotEmpty($response->json('review.validated_at'));
        $this->assertSame(1, DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->count());
        $this->assertDatabaseHas('deal_reviews', [
            'deal_id' => $deal->deal_id,
            'payment_mode_id' => $selections['payment_mode_id'],
            'payment_term_id' => $selections['payment_term_id'],
            'vat_type_id' => $selections['vat_type_id'],
            'sale_category' => 'products',
            'is_government' => false,
            'withholding_2307_rate_id' => null,
            'subtotal' => '112.00',
            'vat_amount' => '12.00',
            'withholding_amount' => '1.00',
            'total' => '111.00',
            'validated_by' => $validator->id,
            'approved_by' => null,
            'approved_at' => null,
        ]);
        $this->assertNotNull(DB::table('deal_reviews')
            ->where('deal_id', $deal->deal_id)
            ->value('validated_at'));

        $event = StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('event_type', 'review.validated')
            ->sole();
        $this->assertSame('accounting', $event->stage);
        $this->assertSame($validator->id, $event->actor_user_id);
    }

    public function test_ac38_blocking_check_returns_its_name_and_records_no_review(): void
    {
        $validator = $this->actor('super_admin');
        $deal = $this->dealWithItem('112.00');
        $selections = $this->selections();
        $selections['payment_mode_id'] = null;

        $this->actingAs($validator, 'sanctum')
            ->postJson($this->validateUrl($deal), $selections)
            ->assertUnprocessable()
            ->assertJsonFragment(['check_name' => 'PaymentMode']);

        $this->assertSame(0, DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->count());
        $this->assertPaymentModeCheckFailedEvent($deal, $validator);
    }

    public function test_ac39_revalidation_overwrites_the_single_review_with_latest_values(): void
    {
        $firstValidator = $this->actor('super_admin');
        $secondValidator = $this->actor('dept_head');
        $deal = $this->dealWithItem('112.00');

        $firstResponse = $this->actingAs($firstValidator, 'sanctum')
            ->postJson($this->validateUrl($deal), $this->selections('inclusive', 'products'))
            ->assertOk();
        $firstValidatedAt = Carbon::parse($firstResponse->json('review.validated_at'));

        Carbon::setTestNow($firstValidatedAt->copy()->addSecond());
        try {
            $secondSelections = $this->selections('zero-rated', 'services');
            $secondResponse = $this->actingAs($secondValidator, 'sanctum')
                ->postJson($this->validateUrl($deal), $secondSelections)
                ->assertOk()
                ->assertJsonPath('review.payment_mode_id', $secondSelections['payment_mode_id'])
                ->assertJsonPath('review.payment_term_id', $secondSelections['payment_term_id'])
                ->assertJsonPath('review.vat_type_id', $secondSelections['vat_type_id'])
                ->assertJsonPath('review.sale_category', 'services')
                ->assertJsonPath('review.is_government', false)
                ->assertJsonPath('review.subtotal', '112.00')
                ->assertJsonPath('review.vat_amount', '0.00')
                ->assertJsonPath('review.withholding_amount', '1.12')
                ->assertJsonPath('review.total', '110.88')
                ->assertJsonPath('review.validated_by', $secondValidator->id);
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame(1, DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->count());
        $review = DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->first();
        $this->assertSame($secondSelections['payment_mode_id'], (int) $review->payment_mode_id);
        $this->assertSame($secondSelections['payment_term_id'], (int) $review->payment_term_id);
        $this->assertSame($secondSelections['vat_type_id'], (int) $review->vat_type_id);
        $this->assertSame('services', $review->sale_category);
        $this->assertSame(0, (int) $review->is_government);
        $this->assertDecimal('112.00', $review->subtotal);
        $this->assertDecimal('0.00', $review->vat_amount);
        $this->assertDecimal('1.12', $review->withholding_amount);
        $this->assertDecimal('110.88', $review->total);
        $this->assertSame($secondValidator->id, (int) $review->validated_by);
        $this->assertTrue(Carbon::parse($review->validated_at)->greaterThan($firstValidatedAt));
        $this->assertTrue(Carbon::parse($review->validated_at)
            ->equalTo(Carbon::parse($secondResponse->json('review.validated_at'))));
    }

    public function test_failed_revalidation_leaves_the_existing_review_unchanged(): void
    {
        $validator = $this->actor('super_admin');
        $deal = $this->dealWithItem('112.00');

        $this->actingAs($validator, 'sanctum')
            ->postJson($this->validateUrl($deal), $this->selections())
            ->assertOk();
        $beforeReview = DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->first();

        $invalidSelections = $this->selections();
        $invalidSelections['payment_mode_id'] = null;
        $this->actingAs($validator, 'sanctum')
            ->postJson($this->validateUrl($deal), $invalidSelections)
            ->assertUnprocessable()
            ->assertJsonFragment(['check_name' => 'PaymentMode']);

        $this->assertEquals(
            $beforeReview,
            DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->first(),
        );
        $this->assertPaymentModeCheckFailedEvent($deal, $validator);
    }

    public function test_ac40_validation_after_approval_returns_409_without_changes(): void
    {
        $validator = $this->actor('super_admin');
        $deal = $this->dealWithItem('112.00');
        $this->approvedReview($deal, $validator->id);
        $deal->stages()->where('stage', 'accounting')->update(['status' => 'done']);
        $deal->stages()->where('stage', 'purchasing')->update(['status' => 'in_progress']);
        $beforeReview = DB::table('deal_reviews')->where('deal_id', $deal->deal_id)->first();
        $beforeStages = $this->stageSnapshot($deal);
        $beforeEvents = $this->eventSnapshot($deal);

        $this->actingAs($validator, 'sanctum')
            ->postJson($this->validateUrl($deal), $this->selections())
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
        $user = $this->actor('super_admin');
        $deal = $this->dealWithItem('112.00');

        $this->actingAs($user, 'sanctum')
            ->postJson($this->validateUrl($deal), $this->selections())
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
        $validator = $this->actor('super_admin');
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
                    ->postJson($this->validateUrl($deal), $this->selections());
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

    public function test_ac05_unpaid_balance_warning_is_pending_definition(): void
    {
        $this->markTestSkipped('Pending: unpaid-balance source not defined (Open Item 6)');
    }

    private function assertCalculatedAmounts(
        string $gross,
        array $selections,
        string $subtotal,
        string $vat,
        string $withholding,
        string $total,
    ): void {
        $validator = $this->actor('super_admin');
        $deal = $this->dealWithItem($gross);

        $this->actingAs($validator, 'sanctum')
            ->postJson($this->validateUrl($deal), $selections)
            ->assertOk()
            ->assertJsonPath('review.subtotal', $subtotal)
            ->assertJsonPath('review.vat_amount', $vat)
            ->assertJsonPath('review.withholding_amount', $withholding)
            ->assertJsonPath('review.total', $total);
    }

    private function assertPaymentModeCheckFailedEvent(Deal $deal, User $actor): void
    {
        $event = StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('event_type', 'check.failed')
            ->sole();

        $this->assertSame('accounting', $event->stage);
        $this->assertSame($actor->id, $event->actor_user_id);
        $this->assertSame('PaymentMode', $event->payload['check_name']);
        $this->assertSame('A valid payment mode must be selected.', $event->payload['reason']);
    }

    private function assertDecimal(string $expected, mixed $actual): void
    {
        $this->assertSame($expected, number_format((float) $actual, 2, '.', ''));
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
            'payment_mode_id' => $this->lookupId('payment_modes', 'cash'),
            'payment_term_id' => null,
            'vat_type_id' => $this->lookupId('vat_types', 'inclusive'),
            'sale_category' => 'products',
            'is_government' => false,
            'withholding_2307_rate_id' => null,
            'subtotal' => '112.00',
            'vat_amount' => '12.00',
            'withholding_amount' => '1.00',
            'total' => '111.00',
            'validated_by' => $userId,
            'validated_at' => now(),
            'approved_by' => $userId,
            'approved_at' => now(),
            'return_reason' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function selections(
        string $vatType = 'inclusive',
        string $saleCategory = 'products',
        bool $isGovernment = false,
    ): array {
        return [
            'payment_mode_id' => $this->lookupId('payment_modes', 'cash'),
            'payment_term_id' => DB::table('payment_terms')
                ->where('name', '30 DAYS TERMS')
                ->where('type', 'client')
                ->value('id'),
            'vat_type_id' => $this->lookupId('vat_types', $vatType),
            'sale_category' => $saleCategory,
            'is_government' => $isGovernment,
        ];
    }

    private function lookupId(string $table, string $name): int
    {
        return (int) DB::table($table)->where('name', $name)->value('id');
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
