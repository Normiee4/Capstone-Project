<?php

namespace Tests\Feature\OrderTracking;

use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\StageAssignment;
use App\Models\OrderTracking\StageEvent;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\OrderTrackingLookupSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class AccountingHoldTest extends TestCase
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

    public function test_ac191_unpaid_deals_are_listed_and_warn_on_validation(): void
    {
        $actor = $this->accountingActor();
        $deal = $this->deal('client-a');
        $later = $this->deal('client-a');
        $this->invoice($later, 'SI-LATER', '2026-12-10');
        $earlier = $this->deal('client-a');
        $this->invoice($earlier, 'SI-EARLIER', '2026-11-02');

        $this->actingAs($actor, 'sanctum')
            ->getJson($this->url($deal, 'unpaid-deals'))
            ->assertOk()
            ->assertExactJson(['data' => [
                [
                    'deal_id' => $earlier->deal_id,
                    'deal_number' => $earlier->deal_number,
                    'invoice_number' => 'SI-EARLIER',
                    'si_date' => '2026-11-02',
                    'total' => '198.21',
                ],
                [
                    'deal_id' => $later->deal_id,
                    'deal_number' => $later->deal_number,
                    'invoice_number' => 'SI-LATER',
                    'si_date' => '2026-12-10',
                    'total' => '198.21',
                ],
            ]])
            ->assertJsonPath('data.0.invoice_number', 'SI-EARLIER');

        $this->actingAs($actor, 'sanctum')
            ->postJson($this->url($deal, 'validate'))
            ->assertOk()
            ->assertJsonPath('warnings', [[
                'code' => 'UnpaidBalance',
                'message' => 'The client has previous unpaid deals.',
            ]]);
        $this->assertSame(0, StageEvent::query()->where('event_type', 'check.failed')->count());
    }

    public function test_ac192_paid_closed_uninvoiced_and_other_clients_deals_do_not_count(): void
    {
        $actor = $this->accountingActor();
        $deal = $this->deal('client-a');
        $this->invoice($deal, 'SI-SELF', '2026-12-01');

        $this->deal('client-a');
        foreach (['completed', 'cancelled'] as $status) {
            $closed = $this->deal('client-a');
            $closed->update(['status' => $status]);
            $this->invoice($closed, 'SI-'.$status, '2026-12-01');
        }
        $collected = $this->deal('client-a');
        $collected->stages()->where('stage', 'collection')->update(['status' => 'done']);
        $this->invoice($collected, 'SI-COLLECTED', '2026-12-01');
        $this->invoice($this->deal('client-b'), 'SI-OTHER', '2026-12-01');

        $this->actingAs($actor, 'sanctum')
            ->getJson($this->url($deal, 'unpaid-deals'))
            ->assertOk()
            ->assertExactJson(['data' => []]);
        $this->actingAs($actor, 'sanctum')
            ->postJson($this->url($deal, 'validate'))
            ->assertOk()
            ->assertJsonPath('warnings', []);
    }

    public function test_ac193_unpaid_deals_need_access_to_the_accounting_stage(): void
    {
        $deal = $this->deal('client-a');

        $this->getJson($this->url($deal, 'unpaid-deals'))->assertUnauthorized();

        $this->actingAs($this->purchaser(), 'sanctum')
            ->getJson($this->url($deal, 'unpaid-deals'))
            ->assertForbidden();
    }

    public function test_ac194_hold_records_the_reason_with_or_without_a_review(): void
    {
        $actor = $this->accountingActor();

        foreach ([false, true] as $validated) {
            $deal = $this->deal('client-a');
            if ($validated) {
                $this->actingAs($actor, 'sanctum')->postJson($this->url($deal, 'validate'))->assertOk();
            }
            Event::fake([TrackingActionCompleted::class]);

            $this->actingAs($actor, 'sanctum')
                ->postJson($this->url($deal, 'hold'), ['reason' => 'Two invoices are overdue'])
                ->assertOk()
                ->assertJsonPath('review.deal_id', $deal->deal_id)
                ->assertJsonPath('review.hold_reason', 'Two invoices are overdue')
                ->assertJsonPath('review.held_by', $actor->id)
                ->assertJsonPath('review.validated_by', $validated ? $actor->id : null);

            $review = $deal->review()->sole();
            $this->assertNotNull($review->held_at);
            $this->assertSame($validated, $review->validated_at !== null);
            $this->assertSame('in_progress', $deal->stages()->where('stage', 'accounting')->value('status'));
            $event = $deal->stageEvents()->where('event_type', 'review.held')->sole();
            $this->assertSame('accounting', $event->stage);
            $this->assertSame($actor->id, $event->actor_user_id);
            $this->assertEquals([
                'reason' => 'Two invoices are overdue',
                'deal_review_id' => $review->deal_review_id,
            ], $event->payload);
            Event::assertDispatchedTimes(TrackingActionCompleted::class, 1);

            $this->actingAs($actor, 'sanctum')
                ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/timeline")
                ->assertOk()
                ->assertJsonFragment(['type' => 'review.held'])
                ->assertJsonFragment(['reason' => 'Two invoices are overdue'])
                ->assertJsonPath('data.accounting_review.hold_reason', 'Two invoices are overdue');
        }
    }

    public function test_ac195_a_deal_on_hold_cannot_be_validated_approved_returned_or_held(): void
    {
        $actor = $this->accountingActor();
        $deal = $this->deal('client-a');
        $this->actingAs($actor, 'sanctum')->postJson($this->url($deal, 'validate'))->assertOk();
        $this->actingAs($actor, 'sanctum')
            ->postJson($this->url($deal, 'hold'), ['reason' => 'Waiting'])
            ->assertOk();
        $before = $this->snapshot($deal);

        foreach ([
            'validate' => [],
            'approve' => [],
            'return' => ['reason' => 'Fix it'],
            'hold' => ['reason' => 'Again'],
        ] as $action => $body) {
            $this->actingAs($actor, 'sanctum')
                ->postJson($this->url($deal, $action), $body)
                ->assertConflict();
        }

        $this->assertEquals($before, $this->snapshot($deal));
    }

    public function test_ac196_release_allows_approval_without_validating_again(): void
    {
        $actor = $this->accountingActor();
        $deal = $this->deal('client-a');
        $this->actingAs($actor, 'sanctum')->postJson($this->url($deal, 'validate'))->assertOk();
        $this->actingAs($actor, 'sanctum')
            ->postJson($this->url($deal, 'hold'), ['reason' => 'Waiting'])
            ->assertOk();

        $this->actingAs($actor, 'sanctum')
            ->postJson($this->url($deal, 'release'))
            ->assertOk()
            ->assertJsonPath('review.hold_reason', null)
            ->assertJsonPath('review.held_by', null)
            ->assertJsonPath('review.held_at', null)
            ->assertJsonPath('review.validated_by', $actor->id);
        $event = $deal->stageEvents()->where('event_type', 'review.released')->sole();
        $this->assertSame(['deal_review_id' => $deal->review()->sole()->deal_review_id], $event->payload);

        $this->actingAs($actor, 'sanctum')->postJson($this->url($deal, 'approve'))->assertOk();
    }

    public function test_ac197_release_without_a_hold_returns_409(): void
    {
        $actor = $this->accountingActor();
        $deal = $this->deal('client-a');

        $this->actingAs($actor, 'sanctum')->postJson($this->url($deal, 'release'))->assertConflict();
        $this->actingAs($actor, 'sanctum')->postJson($this->url($deal, 'validate'))->assertOk();
        $before = $this->snapshot($deal);
        $this->actingAs($actor, 'sanctum')->postJson($this->url($deal, 'release'))->assertConflict();

        $this->assertEquals($before, $this->snapshot($deal));
    }

    public function test_ac198_hold_needs_an_open_stage_and_a_valid_reason(): void
    {
        $actor = $this->accountingActor();

        foreach (['returned', 'ready', 'done'] as $status) {
            $deal = $this->deal('client-a', $status);
            $before = $this->snapshot($deal);
            $this->actingAs($actor, 'sanctum')
                ->postJson($this->url($deal, 'hold'), ['reason' => 'Waiting'])
                ->assertConflict();
            $this->assertEquals($before, $this->snapshot($deal));
        }

        $deal = $this->deal('client-a');
        $before = $this->snapshot($deal);
        foreach ([[], ['reason' => ['x']], ['reason' => str_repeat('a', 1001)]] as $body) {
            $this->actingAs($actor, 'sanctum')
                ->postJson($this->url($deal, 'hold'), $body)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('reason');
        }
        $this->assertEquals($before, $this->snapshot($deal));
    }

    public function test_ac199_hold_and_release_need_accounting_approval_rights(): void
    {
        $deal = $this->deal('client-a');
        $before = $this->snapshot($deal);

        $this->postJson($this->url($deal, 'hold'), ['reason' => 'Waiting'])->assertUnauthorized();
        $this->postJson($this->url($deal, 'release'))->assertUnauthorized();

        $purchaser = $this->purchaser();
        $this->actingAs($purchaser, 'sanctum')
            ->postJson($this->url($deal, 'hold'), ['reason' => 'Waiting'])
            ->assertForbidden();
        $this->actingAs($purchaser, 'sanctum')
            ->postJson($this->url($deal, 'release'))
            ->assertForbidden();

        $this->assertEquals($before, $this->snapshot($deal));
    }

    private function url(Deal $deal, string $action): string
    {
        return "/api/v1/order-tracking/deals/{$deal->deal_id}/accounting/{$action}";
    }

    private function accountingActor(): User
    {
        return $this->stageHead('accounting');
    }

    private function purchaser(): User
    {
        return $this->stageEmployee('purchasing');
    }

    private function stageEmployee(string $stage): User
    {
        $user = User::factory()->create([
            'role_id' => Role::where('role_name', 'employee')->value('role_id'),
            'status' => 'active',
        ]);
        StageAssignment::create(['user_id' => $user->id, 'stage' => $stage]);

        return $user;
    }

    private function deal(string $client, string $accountingStatus = 'in_progress'): Deal
    {
        $deal = Deal::create([
            'deal_number' => 'Hold deal '.uniqid(),
            'bitrix_client_ref' => $client,
            'status' => 'active',
            'imported_at' => now(),
        ]);
        $deal->stages()->createMany([
            ['stage' => 'accounting', 'status' => $accountingStatus],
            ['stage' => 'purchasing', 'status' => 'not_started'],
            ['stage' => 'collection', 'status' => 'not_started'],
        ]);
        $deal->items()->create([
            'product_name' => 'Synthetic hold item',
            'quantity' => 2,
            'unit_price' => '100.00',
        ]);

        return $deal;
    }

    private function invoice(Deal $deal, string $number, string $siDate): void
    {
        DB::table('sales_invoices')->insert([
            'invoice_number' => $number,
            'deal_id' => $deal->deal_id,
            'si_date' => $siDate,
            'vat_type_id' => DB::table('vat_types')->where('name', 'inclusive')->value('id'),
            'gross' => '200.00',
            'vat_amount' => '21.43',
            'net' => '178.57',
            'withholding_amount' => '1.79',
            'total' => '198.21',
            'gross_profit' => '200.00',
            'status' => 'issued',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function snapshot(Deal $deal): array
    {
        return array_map(
            fn (string $table): array => DB::table($table)->where('deal_id', $deal->deal_id)->get()->toArray(),
            ['deal_reviews', 'deal_stages', 'stage_events'],
        );
    }
}
