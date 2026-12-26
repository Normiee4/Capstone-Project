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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DeliveryStageTest extends TestCase
{
    use HandlesDeals;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);
        Storage::fake('local');
    }

    public function test_ac161_valid_schedule_creates_delivery_and_dispatches_action_completed(): void
    {
        $this->assertDeliveriesSchemaExists();
        $actor = $this->deliveryActor();
        $deal = $this->deal();
        $this->dealItem($deal);
        $invoice = $this->approvedReviewAndInvoice($deal, $actor);
        Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:30:00'));

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/deliveries", [
                'schedule_date' => '2026-12-20',
                'slot' => 'AM',
                'address' => '123 Delivery Street',
                'personnel' => ['Juan Dela Cruz', 'Maria Santos'],
            ])
            ->assertCreated();

        $this->assertSame(
            ['delivery_id', 'deal_id', 'invoice_id', 'schedule_date', 'slot', 'address', 'personnel', 'cod_collected_amount', 'delivered_at', 'status', 'box_count', 'vehicle_type', 'remarks', 'has_proof_photo'],
            array_keys($response->json()),
        );
        $this->assertSame($deal->deal_id, $response->json('deal_id'));
        $this->assertSame($invoice->invoice_id, $response->json('invoice_id'));
        $this->assertSame('2026-12-20', $response->json('schedule_date'));
        $this->assertSame('AM', $response->json('slot'));
        $this->assertSame('123 Delivery Street', $response->json('address'));
        $this->assertSame(['Juan Dela Cruz', 'Maria Santos'], $response->json('personnel'));
        $this->assertNull($response->json('cod_collected_amount'));
        $this->assertNull($response->json('delivered_at'));
        $this->assertSame('scheduled', $response->json('status'));

        $delivery = DB::table('deliveries')->where('deal_id', $deal->deal_id)->first();
        $this->assertNotNull($delivery);
        $this->assertSame($deal->deal_id, $delivery->deal_id);
        $this->assertSame($invoice->invoice_id, $delivery->invoice_id);
        $this->assertSame('2026-12-20', $delivery->schedule_date);
        $this->assertSame('AM', $delivery->slot);
        $this->assertSame('123 Delivery Street', $delivery->address);
        $this->assertSame(['Juan Dela Cruz', 'Maria Santos'], json_decode($delivery->personnel, true));
        $this->assertNull($delivery->cod_collected_amount);
        $this->assertNull($delivery->delivered_at);
        $this->assertSame('scheduled', $delivery->status);
        $this->assertSame(1, DB::table('deliveries')->where('deal_id', $deal->deal_id)->count());

        $deliveryStage = $deal->stages()->where('stage', 'delivery')->firstOrFail();
        $this->assertSame('in_progress', $deliveryStage->status);
        $this->assertTrue($deliveryStage->started_at->equalTo(Carbon::parse('2026-12-14 09:00:00')));
        $this->assertNull($deliveryStage->completed_at);

        $event = StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'delivery')
            ->where('event_type', 'delivery.scheduled')
            ->firstOrFail();
        $this->assertEqualsCanonicalizing(['delivery_id', 'schedule_date', 'slot'], array_keys($event->payload));
        $this->assertSame($delivery->delivery_id, $event->payload['delivery_id']);
        $this->assertSame('2026-12-20', $event->payload['schedule_date']);
        $this->assertSame('AM', $event->payload['slot']);

        Event::assertDispatchedTimes(TrackingActionCompleted::class, 1);
        Event::assertNotDispatched(DealStageCompleted::class);
        Event::assertDispatched(TrackingActionCompleted::class, function (TrackingActionCompleted $event) use ($deal, $actor): bool {
            return $event->deal?->deal_id === $deal->deal_id
                && $event->stage === 'delivery'
                && $event->actor?->id === $actor->id
                && $event->eventType === 'delivery.scheduled';
        });
        Carbon::setTestNow();
    }

    public function test_ac162_missing_or_invalid_schedule_fields_return_validation_error_and_write_nothing(): void
    {
        $this->assertDeliveriesSchemaExists();

        $cases = [
            'schedule_date missing' => ['slot' => 'AM', 'address' => 'Valid address', 'personnel' => ['Crew One']],
            'schedule_date invalid' => ['schedule_date' => '12-20-2026', 'slot' => 'AM', 'address' => 'Valid address', 'personnel' => ['Crew One']],
            'slot missing' => ['schedule_date' => '2026-12-20', 'address' => 'Valid address', 'personnel' => ['Crew One']],
            'slot invalid' => ['schedule_date' => '2026-12-20', 'slot' => 'Noon', 'address' => 'Valid address', 'personnel' => ['Crew One']],
            'address missing' => ['schedule_date' => '2026-12-20', 'slot' => 'AM', 'personnel' => ['Crew One']],
            'address too long' => ['schedule_date' => '2026-12-20', 'slot' => 'AM', 'address' => str_repeat('a', 501), 'personnel' => ['Crew One']],
            'personnel missing' => ['schedule_date' => '2026-12-20', 'slot' => 'AM', 'address' => 'Valid address'],
            'personnel empty' => ['schedule_date' => '2026-12-20', 'slot' => 'AM', 'address' => 'Valid address', 'personnel' => []],
            'personnel has eleven items' => ['schedule_date' => '2026-12-20', 'slot' => 'AM', 'address' => 'Valid address', 'personnel' => array_fill(0, 11, 'Crew')],
            'personnel has empty string' => ['schedule_date' => '2026-12-20', 'slot' => 'AM', 'address' => 'Valid address', 'personnel' => ['']],
            'personnel item too long' => ['schedule_date' => '2026-12-20', 'slot' => 'AM', 'address' => 'Valid address', 'personnel' => [str_repeat('a', 101)]],
        ];

        foreach ($cases as $payload) {
            $actor = $this->deliveryActor();
            $deal = $this->deal();
            $this->dealItem($deal);
            $this->approvedReviewAndInvoice($deal, $actor);
            $before = $this->deliverySnapshot($deal);
            Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);

            $this->actingAs($actor, 'sanctum')
                ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/deliveries", $payload)
                ->assertUnprocessable();

            $this->assertEquals($before, $this->deliverySnapshot($deal));
            $this->assertSame(0, DB::table('deliveries')->where('deal_id', $deal->deal_id)->count());
            Event::assertNotDispatched(TrackingActionCompleted::class);
            Event::assertNotDispatched(DealStageCompleted::class);
        }
    }

    public function test_ac163_second_schedule_request_rejects_not_scheduled(): void
    {
        $this->assertDeliveriesSchemaExists();
        $actor = $this->deliveryActor();
        $deal = $this->deal();
        $this->dealItem($deal);
        $this->approvedReviewAndInvoice($deal, $actor);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/deliveries", [
                'schedule_date' => '2026-12-20',
                'slot' => 'AM',
                'address' => '123 Delivery Street',
                'personnel' => ['Juan Dela Cruz'],
            ])
            ->assertCreated();

        $before = $this->deliverySnapshot($deal);
        $beforeCount = DB::table('deliveries')->where('deal_id', $deal->deal_id)->count();

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/deliveries", [
                'schedule_date' => '2026-12-21',
                'slot' => 'PM',
                'address' => '456 Delivery Street',
                'personnel' => ['Maria Santos'],
            ])
            ->assertUnprocessable();

        $this->assertSame('NotScheduled', $response->json('check_name'));
        $this->assertNotEmpty($response->json('reason'));
        $this->assertSame(['check_name', 'reason'], array_keys($response->json()));
        $this->assertOnlyCheckFailedAdded($before, $deal);
        $this->assertSame($beforeCount, DB::table('deliveries')->where('deal_id', $deal->deal_id)->count());
        $this->assertSame(1, $beforeCount);
        $this->assertSame(1, $this->failedCheckCount($deal, 'NotScheduled'));
    }

    public function test_ac164_authentication_assignment_and_active_stage_guards(): void
    {
        $this->assertDeliveriesSchemaExists();

        $scheduleDeal = $this->deal();
        $scheduleActor = $this->deliveryActor();
        $this->dealItem($scheduleDeal);
        $this->approvedReviewAndInvoice($scheduleDeal, $scheduleActor);
        $beforeSchedule = $this->deliverySnapshot($scheduleDeal);

        $this->postJson("/api/v1/order-tracking/deals/{$scheduleDeal->deal_id}/deliveries", [
            'schedule_date' => '2026-12-20',
            'slot' => 'AM',
            'address' => 'No Auth',
            'personnel' => ['Crew'],
        ])->assertUnauthorized();
        $this->assertEquals($beforeSchedule, $this->deliverySnapshot($scheduleDeal));

        $unassigned = $this->actor('employee');
        $this->actingAs($unassigned, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$scheduleDeal->deal_id}/deliveries", [
                'schedule_date' => '2026-12-20',
                'slot' => 'AM',
                'address' => 'No Assignment',
                'personnel' => ['Crew'],
            ])
            ->assertForbidden();
        $this->assertEquals($beforeSchedule, $this->deliverySnapshot($scheduleDeal));

        $scheduleDeal->stages()->where('stage', 'delivery')->update([
            'status' => 'done',
            'completed_at' => now(),
        ]);
        $inactiveSchedule = $this->deliverySnapshot($scheduleDeal);
        $this->actingAs($scheduleActor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$scheduleDeal->deal_id}/deliveries", [
                'schedule_date' => '2026-12-20',
                'slot' => 'AM',
                'address' => 'Inactive',
                'personnel' => ['Crew'],
            ])
            ->assertForbidden();
        $this->assertEquals($inactiveSchedule, $this->deliverySnapshot($scheduleDeal));

        $confirmDeal = $this->deal();
        $confirmActor = $this->deliveryActor();
        $this->dealItem($confirmDeal);
        $invoice = $this->approvedReviewAndInvoice($confirmDeal, $confirmActor);
        $delivery = $this->insertScheduledDelivery($confirmDeal, $invoice);

        $beforeConfirm = $this->deliverySnapshot($confirmDeal);
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/v1/order-tracking/deliveries/{$delivery->delivery_id}/confirm", [])
            ->assertUnauthorized();
        $this->assertEquals($beforeConfirm, $this->deliverySnapshot($confirmDeal));

        $this->actingAs($unassigned, 'sanctum')
            ->postJson("/api/v1/order-tracking/deliveries/{$delivery->delivery_id}/confirm", [])
            ->assertForbidden();
        $this->assertEquals($beforeConfirm, $this->deliverySnapshot($confirmDeal));

        $confirmDeal->stages()->where('stage', 'delivery')->update([
            'status' => 'done',
            'completed_at' => now(),
        ]);
        $inactiveConfirm = $this->deliverySnapshot($confirmDeal);
        $this->actingAs($confirmActor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deliveries/{$delivery->delivery_id}/confirm", [])
            ->assertForbidden();
        $this->assertEquals($inactiveConfirm, $this->deliverySnapshot($confirmDeal));
    }

    public function test_ac165_confirm_non_cod_delivery_makes_delivery_ready(): void
    {
        $this->assertDeliveriesSchemaExists();
        $actor = $this->deliveryActor();
        $deal = $this->deal();
        $this->dealItem($deal);
        $invoice = $this->approvedReviewAndInvoice($deal, $actor, 'cash');
        $delivery = $this->insertScheduledDelivery($deal, $invoice);
        Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);
        Carbon::setTestNow(Carbon::parse('2026-12-15 11:15:30'));

        $response = $this->actingAs($actor, 'sanctum')
            ->confirm($delivery->delivery_id)
            ->assertOk();

        $this->assertSame(
            ['delivery_id', 'deal_id', 'invoice_id', 'schedule_date', 'slot', 'address', 'personnel', 'cod_collected_amount', 'delivered_at', 'status', 'box_count', 'vehicle_type', 'remarks', 'has_proof_photo', 'stages'],
            array_keys($response->json()),
        );
        $this->assertSame($delivery->delivery_id, $response->json('delivery_id'));
        $this->assertSame($deal->deal_id, $response->json('deal_id'));
        $this->assertSame($invoice->invoice_id, $response->json('invoice_id'));
        $this->assertSame('2026-12-20', $response->json('schedule_date'));
        $this->assertSame('AM', $response->json('slot'));
        $this->assertSame('Confirm Address', $response->json('address'));
        $this->assertSame(['Delivery Crew'], $response->json('personnel'));
        $this->assertNull($response->json('cod_collected_amount'));
        $this->assertSame('2026-12-15 11:15:30', $response->json('delivered_at'));
        $this->assertSame('delivered', $response->json('status'));
        $this->assertSame(['delivery', 'collection'], array_keys($response->json('stages')));
        $this->assertSame('ready', $response->json('stages.delivery'));
        $this->assertSame('not_started', $response->json('stages.collection'));

        $deliveryRow = DB::table('deliveries')->where('delivery_id', $delivery->delivery_id)->first();
        $this->assertSame($invoice->invoice_id, $deliveryRow->invoice_id);
        $this->assertSame('delivered', $deliveryRow->status);
        $this->assertNull($deliveryRow->cod_collected_amount);
        $this->assertSame('2026-12-15 11:15:30', $deliveryRow->delivered_at);

        $deliveryStage = $deal->stages()->where('stage', 'delivery')->firstOrFail();
        $collectionStage = $deal->stages()->where('stage', 'collection')->firstOrFail();
        $this->assertSame('ready', $deliveryStage->status);
        $this->assertTrue($deliveryStage->started_at->equalTo(Carbon::parse('2026-12-14 09:00:00')));
        $this->assertNull($deliveryStage->completed_at);
        $this->assertSame('not_started', $collectionStage->status);
        $this->assertNull($collectionStage->started_at);
        $this->assertNull($collectionStage->completed_at);

        $event = StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'delivery')
            ->where('event_type', 'delivery.confirmed')
            ->firstOrFail();
        $this->assertEqualsCanonicalizing(['delivery_id', 'delivered_at', 'cod_collected_amount'], array_keys($event->payload));
        $this->assertSame($delivery->delivery_id, $event->payload['delivery_id']);
        $this->assertSame('2026-12-15 11:15:30', $event->payload['delivered_at']);
        $this->assertNull($event->payload['cod_collected_amount']);

        Event::assertDispatchedTimes(TrackingActionCompleted::class, 1);
        Event::assertNotDispatched(DealStageCompleted::class);
        Event::assertDispatched(TrackingActionCompleted::class, function (TrackingActionCompleted $event) use ($deal, $actor): bool {
            return $event->deal?->deal_id === $deal->deal_id
                && $event->stage === 'delivery'
                && $event->actor?->id === $actor->id
                && $event->eventType === 'delivery.confirmed';
        });
        Carbon::setTestNow();
    }

    public function test_ac166_confirm_cod_delivery_stores_collected_amount(): void
    {
        $this->assertDeliveriesSchemaExists();

        foreach ([0, '125.50'] as $amount) {
            $actor = $this->deliveryActor();
            $deal = $this->deal();
            $this->dealItem($deal);
            $invoice = $this->approvedReviewAndInvoice($deal, $actor, 'COD');
            $delivery = $this->insertScheduledDelivery($deal, $invoice);
            Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00'));

            $response = $this->actingAs($actor, 'sanctum')
                ->confirm($delivery->delivery_id, ['cod_collected_amount' => $amount])
                ->assertOk();

            $expected = number_format((float) $amount, 2, '.', '');
            $this->assertSame($expected, $response->json('cod_collected_amount'));
            $this->assertSame('delivered', $response->json('status'));

            $row = DB::table('deliveries')->where('delivery_id', $delivery->delivery_id)->first();
            $this->assertSame($expected, number_format((float) $row->cod_collected_amount, 2, '.', ''));

            $event = StageEvent::query()
                ->where('deal_id', $deal->deal_id)
                ->where('stage', 'delivery')
                ->where('event_type', 'delivery.confirmed')
                ->firstOrFail();
            $this->assertSame($expected, $event->payload['cod_collected_amount']);
        }
        Carbon::setTestNow();
    }

    public function test_ac167_confirm_cod_delivery_without_amount_rejects_cod_amount(): void
    {
        $this->assertDeliveriesSchemaExists();
        $actor = $this->deliveryActor();
        $deal = $this->deal();
        $this->dealItem($deal);
        $invoice = $this->approvedReviewAndInvoice($deal, $actor, 'COD');
        $delivery = $this->insertScheduledDelivery($deal, $invoice);
        $before = $this->deliverySnapshot($deal);

        $response = $this->actingAs($actor, 'sanctum')
            ->confirm($delivery->delivery_id)
            ->assertUnprocessable();

        $this->assertSame('CodAmount', $response->json('check_name'));
        $this->assertNotEmpty($response->json('reason'));
        $this->assertSame(['check_name', 'reason'], array_keys($response->json()));
        $this->assertOnlyCheckFailedAdded($before, $deal);

        $row = DB::table('deliveries')->where('delivery_id', $delivery->delivery_id)->first();
        $this->assertSame('scheduled', $row->status);
        $this->assertNull($row->cod_collected_amount);
        $this->assertNull($row->delivered_at);

        $deliveryStage = $deal->stages()->where('stage', 'delivery')->firstOrFail();
        $collectionStage = $deal->stages()->where('stage', 'collection')->firstOrFail();
        $this->assertSame('in_progress', $deliveryStage->status);
        $this->assertNull($deliveryStage->completed_at);
        $this->assertSame('not_started', $collectionStage->status);
        $this->assertNull($collectionStage->started_at);
        $this->assertSame(1, $this->failedCheckCount($deal, 'CodAmount'));
    }

    public function test_ac168_negative_not_numeric_or_more_than_two_decimal_cod_amount_returns_validation_error(): void
    {
        $this->assertDeliveriesSchemaExists();

        foreach ([-1, 'abc', '10.999'] as $amount) {
            $actor = $this->deliveryActor();
            $deal = $this->deal();
            $this->dealItem($deal);
            $invoice = $this->approvedReviewAndInvoice($deal, $actor, 'COD');
            $delivery = $this->insertScheduledDelivery($deal, $invoice);
            $before = $this->deliverySnapshot($deal);
            Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);

            $this->actingAs($actor, 'sanctum')
                ->confirm($delivery->delivery_id, ['cod_collected_amount' => $amount])
                ->assertUnprocessable();

            $this->assertEquals($before, $this->deliverySnapshot($deal));
            $row = DB::table('deliveries')->where('delivery_id', $delivery->delivery_id)->first();
            $this->assertSame('scheduled', $row->status);
            $this->assertNull($row->cod_collected_amount);
            $this->assertNull($row->delivered_at);
            Event::assertNotDispatched(TrackingActionCompleted::class);
            Event::assertNotDispatched(DealStageCompleted::class);
        }
    }

    public function test_ac169_confirming_delivered_delivery_again_is_forbidden(): void
    {
        $this->assertDeliveriesSchemaExists();
        $actor = $this->deliveryActor();
        $deal = $this->deal();
        $this->dealItem($deal);
        $invoice = $this->approvedReviewAndInvoice($deal, $actor);
        $delivery = $this->insertScheduledDelivery($deal, $invoice);

        DB::table('deliveries')->where('delivery_id', $delivery->delivery_id)->update([
            'status' => 'delivered',
            'delivered_at' => '2026-12-15 10:00:00',
        ]);

        foreach (['ready', 'done'] as $status) {
            $deal->stages()->where('stage', 'delivery')->update([
                'status' => $status,
                'completed_at' => $status === 'done' ? '2026-12-15 10:00:00' : null,
            ]);
            $deal->stages()->where('stage', 'collection')->update($status === 'done'
                ? ['status' => 'in_progress', 'started_at' => '2026-12-15 10:00:00']
                : ['status' => 'not_started', 'started_at' => null]);

            $before = $this->deliverySnapshot($deal);
            $this->actingAs($actor, 'sanctum')
                ->confirm($delivery->delivery_id)
                ->assertForbidden();

            $this->assertEquals($before, $this->deliverySnapshot($deal));
        }
        $row = DB::table('deliveries')->where('delivery_id', $delivery->delivery_id)->first();
        $this->assertSame('delivered', $row->status);
    }

    public function test_ac170_confirm_non_cod_delivery_ignores_collected_amount(): void
    {
        $this->assertDeliveriesSchemaExists();
        $actor = $this->deliveryActor();
        $deal = $this->deal();
        $this->dealItem($deal);
        $invoice = $this->approvedReviewAndInvoice($deal, $actor, 'cash');
        $delivery = $this->insertScheduledDelivery($deal, $invoice);
        Carbon::setTestNow(Carbon::parse('2026-12-15 13:00:00'));

        $response = $this->actingAs($actor, 'sanctum')
            ->confirm($delivery->delivery_id, ['cod_collected_amount' => '77.77'])
            ->assertOk();

        $this->assertNull($response->json('cod_collected_amount'));
        $this->assertSame('delivered', $response->json('status'));

        $row = DB::table('deliveries')->where('delivery_id', $delivery->delivery_id)->first();
        $this->assertNull($row->cod_collected_amount);
        $event = StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'delivery')
            ->where('event_type', 'delivery.confirmed')
            ->firstOrFail();
        $this->assertNull($event->payload['cod_collected_amount']);
        Carbon::setTestNow();
    }

    public function test_ac258_schedule_stores_box_count_vehicle_type_and_remarks(): void
    {
        $actor = $this->deliveryActor();
        $deal = $this->deal();
        $this->approvedReviewAndInvoice($deal, $actor);

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/deliveries", [
                ...$this->scheduleData(),
                'box_count' => 3,
                'vehicle_type' => 'L300 van',
                'remarks' => 'Call before arrival',
            ])
            ->assertCreated();

        $this->assertSame(3, $response->json('box_count'));
        $this->assertSame('L300 van', $response->json('vehicle_type'));
        $this->assertSame('Call before arrival', $response->json('remarks'));
        $this->assertFalse($response->json('has_proof_photo'));
        $row = DB::table('deliveries')->where('deal_id', $deal->deal_id)->first();
        $this->assertSame(3, (int) $row->box_count);
        $this->assertSame('L300 van', $row->vehicle_type);
        $this->assertSame('Call before arrival', $row->remarks);
        $this->assertNull($row->proof_photo_path);
    }

    public function test_ac259_schedule_without_box_count_defaults_to_one(): void
    {
        $actor = $this->deliveryActor();
        $deal = $this->deal();
        $this->approvedReviewAndInvoice($deal, $actor);

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/deliveries", $this->scheduleData())
            ->assertCreated();

        $this->assertSame(1, $response->json('box_count'));
        $this->assertNull($response->json('vehicle_type'));
        $this->assertNull($response->json('remarks'));
    }

    public function test_ac260_invalid_box_count_vehicle_type_or_remarks_returns_validation_error(): void
    {
        $actor = $this->deliveryActor();
        $deal = $this->deal();
        $this->approvedReviewAndInvoice($deal, $actor);

        foreach ([
            ['box_count' => 0],
            ['box_count' => 1000],
            ['vehicle_type' => str_repeat('v', 51)],
            ['remarks' => str_repeat('r', 501)],
        ] as $invalid) {
            $this->actingAs($actor, 'sanctum')
                ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/deliveries", [...$this->scheduleData(), ...$invalid])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(array_keys($invalid));
        }

        $this->assertSame(0, DB::table('deliveries')->where('deal_id', $deal->deal_id)->count());
    }

    public function test_ac261_missing_or_invalid_proof_photo_returns_validation_error(): void
    {
        $actor = $this->deliveryActor();
        $deal = $this->deal();
        $invoice = $this->approvedReviewAndInvoice($deal, $actor);
        $delivery = $this->insertScheduledDelivery($deal, $invoice);

        foreach ([
            null,
            UploadedFile::fake()->create('proof.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->image('proof.gif'),
            UploadedFile::fake()->image('proof.png')->size(5121),
        ] as $photo) {
            $this->actingAs($actor, 'sanctum')
                ->post("/api/v1/order-tracking/deliveries/{$delivery->delivery_id}/confirm", $photo ? ['proof_photo' => $photo] : [], ['Accept' => 'application/json'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['proof_photo']);
        }

        $this->assertSame('scheduled', DB::table('deliveries')->where('delivery_id', $delivery->delivery_id)->value('status'));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_ac262_confirm_with_photo_stores_it_privately(): void
    {
        $actor = $this->deliveryActor();
        $deal = $this->deal();
        $invoice = $this->approvedReviewAndInvoice($deal, $actor);
        $delivery = $this->insertScheduledDelivery($deal, $invoice);

        $response = $this->actingAs($actor, 'sanctum')
            ->confirm($delivery->delivery_id)
            ->assertOk();

        $this->assertTrue($response->json('has_proof_photo'));
        $this->assertArrayNotHasKey('proof_photo_path', $response->json());
        $path = DB::table('deliveries')->where('delivery_id', $delivery->delivery_id)->value('proof_photo_path');
        $this->assertStringStartsWith('delivery-proofs/', $path);
        Storage::disk('local')->assertExists($path);
        $this->assertStringNotContainsString($path, $response->getContent());
    }

    public function test_ac263_cod_failure_leaves_no_stored_photo(): void
    {
        $actor = $this->deliveryActor();
        $deal = $this->deal();
        $invoice = $this->approvedReviewAndInvoice($deal, $actor, 'COD');
        $delivery = $this->insertScheduledDelivery($deal, $invoice);

        $this->actingAs($actor, 'sanctum')
            ->confirm($delivery->delivery_id)
            ->assertUnprocessable()
            ->assertJsonPath('check_name', 'CodAmount');

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertNull(DB::table('deliveries')->where('delivery_id', $delivery->delivery_id)->value('proof_photo_path'));
    }

    public function test_ac264_board_lists_the_days_visible_deliveries_am_first(): void
    {
        $viewer = $this->actor('employee');
        $crew = $this->deliveryActor();
        $pm = $this->boardDeal($viewer, $crew, '2026-12-20', 'PM');
        $am = $this->boardDeal($viewer, $crew, '2026-12-20', 'AM');
        $this->boardDeal(null, $crew, '2026-12-20', 'AM');
        $this->boardDeal($viewer, $crew, '2026-12-21', 'AM');

        $response = $this->actingAs($viewer, 'sanctum')
            ->getJson('/api/v1/order-tracking/deliveries?date=2026-12-20')
            ->assertOk();

        $this->assertSame('2026-12-20', $response->json('date'));
        $this->assertSame([$am->deal_id, $pm->deal_id], array_column($response->json('data'), 'deal_id'));
        $row = $response->json('data.0');
        $this->assertSame([
            'delivery_id', 'deal_id', 'deal_number', 'client_name', 'address', 'sales_agent', 'payment_mode',
            'document_type', 'invoice_number', 'si_date', 'schedule_date', 'slot', 'box_count', 'personnel',
            'vehicle_type', 'remarks', 'status', 'delivered_at', 'has_proof_photo',
        ], array_keys($row));
        $this->assertSame($am->deal_number, $row['deal_number']);
        $this->assertSame('Board Client', $row['client_name']);
        $this->assertSame('Board Agent', $row['sales_agent']);
        $this->assertSame('cash', $row['payment_mode']);
        $this->assertSame('si', $row['document_type']);
        $this->assertSame('SI-DELIVERY-'.$am->deal_id, $row['invoice_number']);
        $this->assertSame('2026-12-14', $row['si_date']);
        $this->assertSame('2026-12-20', $row['schedule_date']);
        $this->assertSame('AM', $row['slot']);
        $this->assertSame(1, $row['box_count']);
        $this->assertSame(['Delivery Crew'], $row['personnel']);
        $this->assertSame('scheduled', $row['status']);
        $this->assertNull($row['delivered_at']);
        $this->assertFalse($row['has_proof_photo']);
    }

    public function test_ac265_board_requires_a_valid_date_and_authentication(): void
    {
        $this->getJson('/api/v1/order-tracking/deliveries?date=2026-12-20')->assertUnauthorized();

        $actor = $this->deliveryActor();
        foreach (['', '?date=20-12-2026', '?date=2026-13-01'] as $query) {
            $this->actingAs($actor, 'sanctum')
                ->getJson('/api/v1/order-tracking/deliveries'.$query)
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['date']);
        }
    }

    public function test_ac266_stickers_are_numbered_per_box(): void
    {
        $crew = $this->deliveryActor();
        $deal = $this->boardDeal(null, $crew, '2026-12-20', 'AM');
        DB::table('deliveries')->where('deal_id', $deal->deal_id)->update(['box_count' => 3]);
        $deliveryId = DB::table('deliveries')->where('deal_id', $deal->deal_id)->value('delivery_id');

        $response = $this->actingAs($crew, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/delivery/stickers")
            ->assertOk();

        $this->assertSame($deliveryId, $response->json('delivery_id'));
        $this->assertSame($deal->deal_number, $response->json('deal_number'));
        $this->assertSame(3, $response->json('box_count'));
        $this->assertSame(['1/3', '2/3', '3/3'], array_column($response->json('stickers'), 'box'));
        $this->assertSame([
            'sequence' => 2,
            'box' => '2/3',
            'delivery_id' => $deliveryId,
            'to' => 'Board Client',
            'where' => 'Confirm Address',
            'invoice_number' => 'SI-DELIVERY-'.$deal->deal_id,
            'document_type' => 'si',
            'from' => 'Board Agent',
        ], $response->json('stickers.1'));
    }

    public function test_ac267_stickers_and_photo_need_a_delivery_and_deal_view(): void
    {
        $crew = $this->deliveryActor();
        $empty = $this->deal();
        foreach (['stickers', 'proof-photo'] as $path) {
            $this->actingAs($crew, 'sanctum')
                ->getJson("/api/v1/order-tracking/deals/{$empty->deal_id}/delivery/{$path}")
                ->assertNotFound();
        }

        $deal = $this->boardDeal(null, $crew, '2026-12-20', 'AM');
        $stranger = $this->actor('employee');
        foreach (['stickers', 'proof-photo'] as $path) {
            $this->actingAs($stranger, 'sanctum')
                ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/delivery/{$path}")
                ->assertForbidden();
        }
    }

    public function test_ac268_proof_photo_is_served_after_confirm(): void
    {
        $actor = $this->deliveryActor();
        $deal = $this->deal();
        $invoice = $this->approvedReviewAndInvoice($deal, $actor);
        $delivery = $this->insertScheduledDelivery($deal, $invoice);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/delivery/proof-photo")
            ->assertNotFound();

        $this->confirm($delivery->delivery_id)->assertOk();
        $path = DB::table('deliveries')->where('delivery_id', $delivery->delivery_id)->value('proof_photo_path');

        $response = $this->get("/api/v1/order-tracking/deals/{$deal->deal_id}/delivery/proof-photo")
            ->assertOk();
        $this->assertSame('image/png', $response->headers->get('Content-Type'));
        $this->assertSame(Storage::disk('local')->get($path), $response->streamedContent());
    }

    public function test_ac269_board_migration_keeps_existing_deliveries(): void
    {
        $migration = require database_path('migrations/2026_12_22_000001_add_delivery_board_fields.php');
        $actor = $this->deliveryActor();
        $deal = $this->deal();
        $invoice = $this->approvedReviewAndInvoice($deal, $actor);
        $migration->down();
        $this->assertFalse(Schema::hasColumn('deliveries', 'box_count'));

        $delivery = $this->insertScheduledDelivery($deal, $invoice);
        $migration->up();

        $row = DB::table('deliveries')->where('delivery_id', $delivery->delivery_id)->first();
        $this->assertSame(1, (int) $row->box_count);
        $this->assertNull($row->proof_photo_path);
        $this->assertSame('Confirm Address', $row->address);

        $migration->down();
        $this->assertSame(1, DB::table('deliveries')->where('delivery_id', $delivery->delivery_id)->count());
        $migration->up();
    }

    private function confirm(int $deliveryId, array $data = []): TestResponse
    {
        return $this->post("/api/v1/order-tracking/deliveries/{$deliveryId}/confirm", [
            'proof_photo' => UploadedFile::fake()->image('proof.png'),
            ...$data,
        ], ['Accept' => 'application/json']);
    }

    private function scheduleData(): array
    {
        return [
            'schedule_date' => '2026-12-20',
            'slot' => 'AM',
            'address' => '123 Delivery Street',
            'personnel' => ['Delivery Crew'],
        ];
    }

    public function test_ac290_board_downloads_as_csv(): void
    {
        $viewer = $this->actor('employee');
        $crew = $this->deliveryActor();
        $deal = $this->boardDeal($viewer, $crew, '2026-12-20', 'AM');
        DB::table('deliveries')->where('deal_id', $deal->deal_id)->update(['personnel' => json_encode(['Ana', 'Ben'])]);

        $json = $this->actingAs($viewer, 'sanctum')
            ->getJson('/api/v1/order-tracking/deliveries?date=2026-12-20')
            ->json('data');
        $response = $this->actingAs($viewer, 'sanctum')
            ->get('/api/v1/order-tracking/deliveries?date=2026-12-20&format=csv')
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=delivery-board-2026-12-20.csv');
        $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));

        $rows = $this->csvRows($response->getContent());
        $this->assertSame(array_keys($json[0]), $rows[0]);
        $this->assertCount(2, $rows);
        $row = array_combine($rows[0], $rows[1]);
        $this->assertSame('Ana; Ben', $row['personnel']);
        $this->assertSame('', $row['delivered_at']);
        $this->assertSame('no', $row['has_proof_photo']);
        $this->assertSame((string) $deal->deal_id, $row['deal_id']);
    }

    public function test_ac291_csv_cells_that_look_like_formulas_are_quoted(): void
    {
        $viewer = $this->actor('employee');
        $deal = $this->boardDeal($viewer, $this->deliveryActor(), '2026-12-20', 'AM');
        $deal->update(['client_name' => '=HYPERLINK("x")']);

        $content = $this->actingAs($viewer, 'sanctum')
            ->get('/api/v1/order-tracking/deliveries?date=2026-12-20&format=csv')
            ->assertOk()
            ->getContent();

        $rows = $this->csvRows($content);
        $this->assertSame('\'=HYPERLINK("x")', array_combine($rows[0], $rows[1])['client_name']);
    }

    public function test_ac292_board_refuses_other_formats(): void
    {
        $this->actingAs($this->deliveryActor(), 'sanctum')
            ->getJson('/api/v1/order-tracking/deliveries?date=2026-12-20&format=pdf')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['format']);
    }

    private function csvRows(string $content): array
    {
        return array_map('str_getcsv', explode("\n", trim($content)));
    }

    private function boardDeal(?User $owner, User $crew, string $date, string $slot): Deal
    {
        $deal = $this->deal();
        $deal->update([
            'client_name' => 'Board Client',
            'sales_agent' => 'Board Agent',
            'sales_owner_user_id' => $owner?->id,
        ]);
        $invoice = $this->approvedReviewAndInvoice($deal, $crew);
        $delivery = $this->insertScheduledDelivery($deal, $invoice);
        DB::table('deliveries')->where('delivery_id', $delivery->delivery_id)->update([
            'schedule_date' => $date,
            'slot' => $slot,
        ]);

        return $deal;
    }

    private function assertDeliveriesSchemaExists(): void
    {
        $this->assertTrue(Schema::hasTable('deliveries'), 'The deliveries table must exist.');
    }

    private function actor(string $roleName): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $roleName)->value('role_id'),
            'status' => 'active',
        ]);
    }

    private function deliveryActor(): User
    {
        $actor = $this->actor('employee');
        StageAssignment::create(['user_id' => $actor->id, 'stage' => 'delivery']);

        return $this->handleStage($actor, 'delivery');
    }

    private function deal(): Deal
    {
        $deal = Deal::create([
            'deal_number' => 'Delivery Deal '.uniqid(),
            'bitrix_client_ref' => 'delivery-client-'.uniqid(),
            'status' => 'active',
            'imported_at' => now(),
        ]);

        $deal->stages()->createMany([
            ['stage' => 'accounting', 'status' => 'done'],
            ['stage' => 'purchasing', 'status' => 'done'],
            ['stage' => 'inventory', 'status' => 'done'],
            ['stage' => 'technical', 'status' => 'not_required'],
            ['stage' => 'invoice', 'status' => 'done'],
            ['stage' => 'delivery', 'status' => 'in_progress'],
            ['stage' => 'collection', 'status' => 'not_started'],
        ]);

        $deal->stages()->where('stage', 'invoice')->update([
            'started_at' => Carbon::parse('2026-12-14 08:30:00'),
            'completed_at' => Carbon::parse('2026-12-14 08:45:00'),
        ]);
        $deal->stages()->where('stage', 'delivery')->update([
            'started_at' => Carbon::parse('2026-12-14 09:00:00'),
            'completed_at' => null,
        ]);
        $deal->stages()->where('stage', 'collection')->update([
            'started_at' => null,
            'completed_at' => null,
        ]);

        return $deal;
    }

    private function dealItem(Deal $deal): object
    {
        return $deal->items()->create([
            'product_name' => 'Delivery Synthetic Unit',
            'quantity' => 2,
            'unit_price' => '100.00',
        ]);
    }

    private function approvedReview(Deal $deal, User $actor): object
    {
        $now = now();
        $reviewId = DB::table('deal_reviews')->insertGetId([
            'deal_id' => $deal->deal_id,
            'validated_by' => $actor->id,
            'validated_at' => $now,
            'approved_by' => $actor->id,
            'approved_at' => $now,
            'return_reason' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ], 'deal_review_id');

        return DB::table('deal_reviews')->where('deal_review_id', $reviewId)->first();
    }

    private function insertInvoice(Deal $deal, string $invoiceNumber, string $paymentModeName = 'cash'): object
    {
        $now = now();

        $invoiceId = DB::table('sales_invoices')->insertGetId([
            'invoice_number' => $invoiceNumber,
            'deal_id' => $deal->deal_id,
            'si_date' => '2026-12-14',
            'payment_mode_id' => DB::table('payment_modes')->where('name', $paymentModeName)->value('id'),
            'vat_type_id' => DB::table('vat_types')->where('name', 'inclusive')->value('id'),
            'sale_category' => 'products',
            'gross' => '200.00',
            'vat_amount' => '21.43',
            'net' => '178.57',
            'withholding_amount' => '1.79',
            'total' => '198.21',
            'gross_profit' => '200.00',
            'status' => 'issued',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'invoice_id');

        return DB::table('sales_invoices')->where('invoice_id', $invoiceId)->first();
    }

    private function approvedReviewAndInvoice(
        Deal $deal,
        User $actor,
        string $paymentModeName = 'cash',
    ): object {
        $this->approvedReview($deal, $actor);

        return $this->insertInvoice($deal, 'SI-DELIVERY-'.$deal->deal_id, $paymentModeName);
    }

    private function insertScheduledDelivery(Deal $deal, object $invoice): object
    {
        $now = now();
        $deliveryId = DB::table('deliveries')->insertGetId([
            'deal_id' => $deal->deal_id,
            'invoice_id' => $invoice->invoice_id,
            'schedule_date' => '2026-12-20',
            'slot' => 'AM',
            'address' => 'Confirm Address',
            'personnel' => json_encode(['Delivery Crew']),
            'cod_collected_amount' => null,
            'delivered_at' => null,
            'status' => 'scheduled',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'delivery_id');

        return DB::table('deliveries')->where('delivery_id', $deliveryId)->first();
    }

    private function failedCheckCount(Deal $deal, string $checkName): int
    {
        return StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'delivery')
            ->where('event_type', 'check.failed')
            ->get()
            ->filter(fn (StageEvent $event): bool => ($event->payload['check_name'] ?? null) === $checkName)
            ->count();
    }

    private function stageSnapshot(Deal $deal): array
    {
        return DB::table('deal_stages')
            ->where('deal_id', $deal->deal_id)
            ->orderBy('deal_stage_id')
            ->get()
            ->toArray();
    }

    private function deliverySnapshot(Deal $deal): array
    {
        return [
            'stages' => DB::table('deal_stages')
                ->where('deal_id', $deal->deal_id)
                ->orderBy('deal_stage_id')
                ->get()
                ->toArray(),
            'deliveries' => DB::table('deliveries')
                ->where('deal_id', $deal->deal_id)
                ->orderBy('delivery_id')
                ->get()
                ->toArray(),
            'events' => DB::table('stage_events')
                ->where('deal_id', $deal->deal_id)
                ->orderBy('event_id')
                ->get()
                ->toArray(),
        ];
    }

    private function assertOnlyCheckFailedAdded(array $before, Deal $deal): void
    {
        $after = $this->deliverySnapshot($deal);

        $this->assertEquals($before['stages'], $after['stages']);
        $this->assertEquals($before['deliveries'], $after['deliveries']);
        $this->assertCount(count($before['events']) + 1, $after['events']);
        $added = array_pop($after['events']);
        $this->assertSame('check.failed', $added->event_type);
        $this->assertSame('delivery', $added->stage);
        $this->assertEquals($before['events'], $after['events']);
    }
}
