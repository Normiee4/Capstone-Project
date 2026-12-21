<?php

namespace Tests\Feature\OrderTracking;

use App\Events\DealStageCompleted;
use App\Events\TrackingActionCompleted;
use App\Jobs\MirrorBitrix24Deal;
use App\Models\Module;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\StageEvent;
use App\Modules\OrderTracking\Services\Bitrix24MirrorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Feature\ModuleRegistry\FakesBitrix24;
use Tests\TestCase;

/** v7.1 slice H. Made-up tokens, URLs and deals only. */
class Bitrix24StageMirrorTest extends TestCase
{
    use FakesBitrix24;
    use RefreshDatabase;

    private const TOKEN = 'made-up-app-token';

    private const URL = '/api/v1/order-tracking/bitrix24/events';

    private const STAGES = ['lead_crm', 'accounting', 'purchasing', 'inventory', 'technical', 'invoice', 'delivery', 'collection'];

    private Module $module;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.bitrix24.app_token', self::TOKEN);
        $this->setUpBitrix24();
        $this->module = $this->dealsModule();
    }

    public function test_ac298_a_missing_wrong_or_unset_token_is_refused(): void
    {
        Queue::fake();
        Log::spy();

        $this->post(self::URL, $this->body('123', token: null))->assertUnauthorized();
        $this->post(self::URL, $this->body('123', token: 'wrong'))->assertUnauthorized();

        config()->set('services.bitrix24.app_token', '');
        $this->post(self::URL, $this->body('123', token: ''))->assertUnauthorized();

        Queue::assertNothingPushed();
        Log::shouldNotHaveReceived('info', [\Mockery::on(fn ($message) => str_contains((string) $message, self::TOKEN))]);
    }

    public function test_ac299_only_deal_updates_with_a_valid_id_are_queued(): void
    {
        Queue::fake();

        $this->post(self::URL, $this->body('123'))->assertOk()->assertExactJson(['queued' => true]);
        $this->post(self::URL, $this->body('124', event: 'ONCRMDEALADD'))->assertOk();
        $this->post(self::URL, $this->body('abc'))->assertUnprocessable();
        $this->post(self::URL, $this->body(str_repeat('9', 21)))->assertUnprocessable();

        Queue::assertPushed(MirrorBitrix24Deal::class, 1);
        Queue::assertPushed(MirrorBitrix24Deal::class, fn (MirrorBitrix24Deal $job) => $job->bitrixDealId === '123');
    }

    public function test_ac300_the_61st_request_in_a_minute_is_throttled(): void
    {
        Queue::fake();

        for ($i = 0; $i < 60; $i++) {
            $this->post(self::URL, $this->body('123'))->assertOk();
        }

        $this->post(self::URL, $this->body('123'))->assertTooManyRequests();
    }

    public function test_ac301_unknown_deals_and_other_pipelines_change_nothing(): void
    {
        Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);
        $this->fakeDeal('555', 'C1:UC_40MQEY');
        $this->mirror('555');

        $deal = $this->deal('556', ['accounting' => 'in_progress']);
        $this->fakeDeal('556', 'C1:UC_40MQEY', category: '0');
        $this->mirror('556');

        $this->assertSame('in_progress', $this->statusOf($deal, 'accounting'));
        $this->assertSame(0, StageEvent::query()->count());
        Event::assertNotDispatched(TrackingActionCompleted::class);
    }

    public function test_ac302_a_mirrored_move_skips_checks_and_writes_stage_mirrored(): void
    {
        Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);
        // No review, so a normal move would fail its checks.
        $deal = $this->deal('600', ['accounting' => 'in_progress']);
        $this->fakeDeal('600', 'C1:UC_40MQEY');

        $this->mirror('600');

        $this->assertSame('done', $this->statusOf($deal, 'accounting'));
        $this->assertSame('done', $this->statusOf($deal, 'purchasing'));
        $this->assertSame('in_progress', $this->statusOf($deal, 'inventory'));
        $this->assertSame(0, StageEvent::query()->where('event_type', 'check.failed')->count());

        $event = StageEvent::query()->sole();
        $this->assertSame(['inventory', 'stage.mirrored', null], [$event->stage, $event->event_type, $event->actor_user_id]);
        $this->assertEquals([
            'bitrix_stage_id' => 'C1:UC_40MQEY',
            'from_stage' => 'accounting',
            'to_stage' => 'inventory',
            'skipped_stages' => ['accounting', 'purchasing'],
        ], $event->payload);

        Event::assertDispatchedTimes(TrackingActionCompleted::class, 1);
        Event::assertDispatched(TrackingActionCompleted::class, fn ($e) => $e->eventType === 'stage.mirrored'
            && $e->actor === null && $e->payload['source'] === 'bitrix24');
        Event::assertDispatchedTimes(DealStageCompleted::class, 2);
        Event::assertDispatched(DealStageCompleted::class, fn ($e) => $e->payload['source'] === 'bitrix24');
    }

    public function test_ac303_running_again_for_the_same_stage_changes_nothing(): void
    {
        $deal = $this->deal('601', ['accounting' => 'in_progress']);
        $this->fakeDeal('601', 'C1:UC_40MQEY');
        $this->mirror('601');

        Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);
        $this->mirror('601');

        $this->assertSame(1, StageEvent::query()->count());
        $this->assertSame('in_progress', $this->statusOf($deal, 'inventory'));
        Event::assertNotDispatched(TrackingActionCompleted::class);
    }

    public function test_ac304_the_mirror_never_moves_backwards(): void
    {
        $deal = $this->deal('602', $this->doneUntil('delivery'));
        $this->fakeDeal('602', 'C1:NEW');

        $this->mirror('602');

        $this->assertSame('in_progress', $this->statusOf($deal, 'delivery'));
        $this->assertSame('done', $this->statusOf($deal, 'purchasing'));
        $this->assertSame(0, StageEvent::query()->count());
    }

    public function test_ac305_a_skipped_technical_stage_is_not_required_unless_started(): void
    {
        $notStarted = $this->deal('603', $this->doneUntil('inventory'));
        $started = $this->deal('604', $this->doneUntil('inventory') + ['technical' => 'in_progress']);
        $this->fakeDeals(['603' => 'C1:UC_F9TDRJ', '604' => 'C1:UC_F9TDRJ']);

        $this->mirror('603');
        $this->mirror('604');

        $this->assertSame('done', $this->statusOf($notStarted, 'inventory'));
        $this->assertSame('not_required', $this->statusOf($notStarted, 'technical'));
        $this->assertSame('in_progress', $this->statusOf($notStarted, 'invoice'));
        $this->assertSame('done', $this->statusOf($started, 'technical'));
        $this->assertSame('in_progress', $this->statusOf($started, 'invoice'));
    }

    public function test_ac306_bitrix_done_completes_the_deal_without_payments(): void
    {
        $deal = $this->deal('605', $this->doneUntil('delivery'));
        $this->fakeDeal('605', 'C1:WON');

        $this->mirror('605');

        $this->assertSame('done', $this->statusOf($deal, 'delivery'));
        $this->assertSame('done', $this->statusOf($deal, 'collection'));
        $this->assertSame('completed', $deal->fresh()->status);
        $event = StageEvent::query()->sole();
        $this->assertSame(['collection', 'done'], [$event->stage, $event->payload['to_stage']]);
        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_ac307_bitrix_unpaid_opens_collection(): void
    {
        $deal = $this->deal('606', $this->doneUntil('delivery'));
        $this->fakeDeal('606', 'C1:UC_5WR1O5');

        $this->mirror('606');

        $this->assertSame('done', $this->statusOf($deal, 'delivery'));
        $this->assertSame('in_progress', $this->statusOf($deal, 'collection'));
        $this->assertSame('active', $deal->fresh()->status);
        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_ac309_ignored_and_unknown_stages_and_closed_deals_change_nothing(): void
    {
        $lost = $this->deal('607', ['accounting' => 'in_progress']);
        $unknown = $this->deal('608', ['accounting' => 'in_progress']);
        $completed = $this->deal('609', ['accounting' => 'in_progress']);
        $completed->forceFill(['status' => 'completed'])->save();
        $this->fakeDeals(['607' => 'C1:LOSE', '608' => 'C1:SOMETHING_NEW', '609' => 'C1:UC_40MQEY']);

        foreach (['607', '608', '609'] as $id) {
            $this->mirror($id);
        }

        foreach ([$lost, $unknown, $completed] as $deal) {
            $this->assertSame('in_progress', $this->statusOf($deal, 'accounting'));
        }
        $this->assertSame(0, StageEvent::query()->count());
    }

    public function test_ac310_a_failed_read_is_retried_three_times_and_changes_nothing(): void
    {
        $deal = $this->deal('610', ['accounting' => 'in_progress']);
        $this->fakeBitrix([], ['*/crm.deal.get*' => Http::response([], 500)]);

        $job = new MirrorBitrix24Deal('610');
        $this->assertSame(4, $job->tries);

        try {
            $job->handle(app(Bitrix24MirrorService::class));
            $this->fail('The failed read should throw so the queue retries.');
        } catch (RuntimeException) {
        }

        $this->assertSame('in_progress', $this->statusOf($deal, 'accounting'));
        $this->assertSame(0, StageEvent::query()->count());
    }

    public function test_ac311_stage_ids_are_sanitized_before_the_map(): void
    {
        $deal = $this->deal('611', ['accounting' => 'in_progress']);
        $this->fakeDeal('611', "\u{200B} c1:uc_40mqey\u{00A0}", category: "1\u{FEFF}");

        $this->mirror('611');

        $this->assertSame('in_progress', $this->statusOf($deal, 'inventory'));
        $this->assertSame('C1:UC_40MQEY', StageEvent::query()->sole()->payload['bitrix_stage_id']);
    }

    public function test_ac313_only_crm_deal_get_is_sent(): void
    {
        $this->deal('612', ['accounting' => 'in_progress']);
        $this->fakeDeal('612', 'C1:UC_K19VIP');

        $this->mirror('612');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/crm.deal.get')
            && str_starts_with($request->url(), self::FAKE_WEBHOOK));
    }

    /** @return array<string, mixed> */
    private function body(string $id, ?string $token = self::TOKEN, string $event = 'ONCRMDEALUPDATE'): array
    {
        return array_filter([
            'event' => $event,
            'data' => ['FIELDS' => ['ID' => $id]],
            'ts' => '1766300000',
            'auth' => $token === null ? null : ['application_token' => $token, 'domain' => 'crm.example.test'],
        ], static fn ($value) => $value !== null);
    }

    private function mirror(string $id): void
    {
        MirrorBitrix24Deal::dispatchSync($id);
    }

    private function fakeDeal(string $id, string $stageId, string $category = '1'): void
    {
        $this->fakeDeals([$id => $stageId], $category);
    }

    /** @param  array<string, string>  $stagesById */
    private function fakeDeals(array $stagesById, string $category = '1'): void
    {
        $this->fakeBitrix([], ['*/crm.deal.get*' => fn (Request $request) => Http::response(['result' => [
            'ID' => (string) $request->data()['id'],
            'TITLE' => 'Deal #'.$request->data()['id'],
            'CATEGORY_ID' => $category,
            'STAGE_ID' => $stagesById[$request->data()['id']] ?? 'C1:NEW',
        ]])]);
    }

    /** @return array<string, string> every stage before $stage done, $stage in progress */
    private function doneUntil(string $stage): array
    {
        $statuses = [];
        foreach (array_slice(self::STAGES, 1) as $key) {
            if ($key === $stage) {
                return $statuses + [$key => 'in_progress'];
            }
            $statuses[$key] = 'done';
        }

        return $statuses;
    }

    /** @param  array<string, string>  $statuses  stages not listed are not_started; lead_crm is done */
    private function deal(string $bitrixId, array $statuses): Deal
    {
        $this->module->records()->create([
            'department_id' => $this->module->department_id,
            'external_id' => $bitrixId,
            'aggregate_key' => "Deal #{$bitrixId}",
            'status' => 'open',
            'source' => 'api',
            'payload' => ['id' => $bitrixId, 'Title' => "Deal #{$bitrixId}"],
        ]);

        $deal = Deal::create([
            'deal_number' => "Deal #{$bitrixId}",
            'bitrix_deal_id' => $bitrixId,
            'bitrix_client_ref' => '7',
            'status' => 'active',
            'imported_at' => now(),
        ]);

        $deal->stages()->createMany(array_map(
            static fn (string $key): array => [
                'stage' => $key,
                'status' => $statuses[$key] ?? ($key === 'lead_crm' ? 'done' : 'not_started'),
            ],
            self::STAGES,
        ));

        return $deal;
    }

    private function statusOf(Deal $deal, string $stage): string
    {
        return $deal->stages()->where('stage', $stage)->value('status');
    }
}
