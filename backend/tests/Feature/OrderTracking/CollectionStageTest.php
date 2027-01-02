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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CollectionStageTest extends TestCase
{
    use CreatesStageHeads;
    use HandlesDeals;
    use RefreshDatabase;

    private const COLLECTION_KEYS = [
        'invoice_id', 'invoice_number', 'document_type', 'si_date', 'payment_term', 'due_date', 'amount_due',
        'withholding_amount', 'paid_amount', 'unpaid_amount', 'latest_payment_date', 'cert_2307_received_on',
        'cert_2307_status', 'status', 'aging', 'sales_agent', 'payments',
    ];

    private const PAYMENT_KEYS = [
        'payment_id', 'amount', 'payment_mode', 'paid_at', 'collection_receipt_number', 'reference_no', 'bank',
        'card_term', 'approval_code', 'cheque_date', 'remarks', 'recorded_by',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_ac270_payment_is_stored_and_collection_becomes_partial(): void
    {
        $cashier = $this->cashier();
        $deal = $this->deal();
        $invoice = $this->invoice($deal, '10000.00');
        Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);

        $response = $this->pay($cashier, $deal, [
            'amount' => '4000.00',
            'payment_mode_id' => $this->modeId('check'),
            'paid_at' => '2026-12-20',
            'collection_receipt_number' => 'CR-1001',
            'reference_no' => 'CHQ-555',
            'bank' => 'Synthetic Bank',
            'cheque_date' => '2026-12-25',
            'remarks' => 'First half',
        ])->assertCreated();

        $this->assertSame(['payment', 'collection'], array_keys($response->json()));
        $this->assertSame(self::PAYMENT_KEYS, array_keys($response->json('payment')));
        $this->assertSame(self::COLLECTION_KEYS, array_keys($response->json('collection')));
        $this->assertSame('4000.00', $response->json('payment.amount'));
        $this->assertSame('check', $response->json('payment.payment_mode'));
        $this->assertSame('2026-12-20', $response->json('payment.paid_at'));
        $this->assertSame('CR-1001', $response->json('payment.collection_receipt_number'));
        $this->assertSame('CHQ-555', $response->json('payment.reference_no'));
        $this->assertSame('Synthetic Bank', $response->json('payment.bank'));
        $this->assertSame('2026-12-25', $response->json('payment.cheque_date'));
        $this->assertSame('First half', $response->json('payment.remarks'));
        $this->assertSame(['id' => $cashier->id, 'name' => $cashier->name], $response->json('payment.recorded_by'));
        $this->assertSame('partial', $response->json('collection.status'));
        $this->assertSame('10000.00', $response->json('collection.amount_due'));
        $this->assertSame('4000.00', $response->json('collection.paid_amount'));
        $this->assertSame('6000.00', $response->json('collection.unpaid_amount'));
        $this->assertSame('2026-12-20', $response->json('collection.latest_payment_date'));

        $row = DB::table('payments')->where('deal_id', $deal->deal_id)->first();
        $this->assertNotNull($row);
        $this->assertSame($invoice->invoice_id, (int) $row->invoice_id);
        $this->assertSame($cashier->id, (int) $row->recorded_by);
        $this->assertSame('CHQ-555', $row->reference_no);

        $event = $this->event($deal, 'payment.recorded');
        $this->assertEqualsCanonicalizing(['payment_id', 'amount', 'paid_at', 'status'], array_keys($event->payload));
        $this->assertSame('partial', $event->payload['status']);
        $this->assertSame('in_progress', $this->stageStatus($deal));
        Event::assertDispatchedTimes(TrackingActionCompleted::class, 1);
        Event::assertNotDispatched(DealStageCompleted::class);
    }

    public function test_ac271_ac16_payment_above_unpaid_amount_stops_at_amount_limit(): void
    {
        $cashier = $this->cashier();
        $deal = $this->deal();
        $this->invoice($deal, '1000.00');

        $this->pay($cashier, $deal, $this->paymentData(['amount' => '1200.00']))
            ->assertUnprocessable()
            ->assertJsonPath('check_name', 'AmountLimit');

        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame('collection', $this->event($deal, 'check.failed')->stage);
    }

    public function test_ac272_invalid_payment_fields_return_validation_error_and_write_nothing(): void
    {
        $cashier = $this->cashier();
        $deal = $this->deal();
        $this->invoice($deal, '1000.00');
        $inactiveId = DB::table('payment_modes')->insertGetId([
            'name' => 'retired mode', 'is_active' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ([
            ['amount' => '0'],
            ['amount' => '10.005'],
            ['payment_mode_id' => $inactiveId],
            ['paid_at' => '2026-12-22'],
            ['paid_at' => null],
        ] as $override) {
            $this->pay($cashier, $deal, $this->paymentData($override))->assertUnprocessable();
        }

        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame(0, StageEvent::query()->where('deal_id', $deal->deal_id)->count());
    }

    public function test_bug009_todays_manila_date_is_accepted_before_utc_reaches_it(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 17:00:00')); // 01:00 on Dec 22 in Manila
        $cashier = $this->cashier();
        $deal = $this->deal();
        $this->invoice($deal, '10000.00', '100.00');

        $this->pay($cashier, $deal, $this->paymentData(['paid_at' => '2026-12-23']))->assertUnprocessable();
        $this->pay($cashier, $deal, $this->paymentData(['paid_at' => '2026-12-22', 'amount' => '10000.00']))->assertCreated();
        $this->record2307($cashier, $deal, '2026-12-23')->assertUnprocessable();
        $this->record2307($cashier, $deal, '2026-12-22')->assertOk();
    }

    public function test_ac273_access_and_stage_guard_block_payments_and_the_2307(): void
    {
        $deal = $this->deal();
        $this->invoice($deal, '1000.00', '10.00');
        $outsider = $this->actor('employee');
        StageAssignment::create(['user_id' => $outsider->id, 'stage' => 'delivery']);

        $this->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/payments", $this->paymentData())->assertUnauthorized();
        $this->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/collection/2307", ['received_on' => '2026-12-21'])->assertUnauthorized();
        $this->pay($outsider, $deal, $this->paymentData())->assertForbidden();
        $this->record2307($outsider, $deal)->assertForbidden();

        $notStarted = $this->deal('not_started');
        $this->invoice($notStarted, '1000.00', '10.00');
        $cashier = $this->cashier();
        $this->pay($cashier, $notStarted, $this->paymentData())->assertForbidden();
        $this->record2307($cashier, $notStarted)->assertForbidden();

        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame(0, StageEvent::query()->count());
    }

    public function test_ac274_ac90_reference_numbers_need_not_be_unique(): void
    {
        $cashier = $this->cashier();
        $deal = $this->deal();
        $this->invoice($deal, '1000.00');

        $this->pay($cashier, $deal, $this->paymentData(['amount' => '100.00', 'reference_no' => 'CHQ-1']))->assertCreated();
        $this->pay($cashier, $deal, $this->paymentData(['amount' => '100.00', 'reference_no' => 'CHQ-1']))->assertCreated();

        $this->assertSame(2, DB::table('payments')->where('reference_no', 'CHQ-1')->count());
    }

    public function test_ac275_fully_paid_invoice_waiting_for_2307_stays_partial(): void
    {
        $cashier = $this->cashier();
        $deal = $this->deal();
        $this->invoice($deal, '10000.00', '100.00');

        $this->pay($cashier, $deal, $this->paymentData(['amount' => '10000.00']))
            ->assertCreated()
            ->assertJsonPath('collection.status', 'partial');

        $this->actingAs($cashier, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/collection")
            ->assertOk()
            ->assertJsonPath('status', 'partial')
            ->assertJsonPath('cert_2307_status', 'pending')
            ->assertJsonPath('withholding_amount', '100.00')
            ->assertJsonPath('unpaid_amount', '0.00');

        $this->assertSame('in_progress', $this->stageStatus($deal));
        $this->assertSame('active', $deal->fresh()->status);
    }

    public function test_ac276_ac94_recording_the_2307_makes_a_paid_deal_ready_to_close(): void
    {
        $cashier = $this->cashier();
        $deal = $this->deal();
        $invoice = $this->invoice($deal, '10000.00', '100.00');
        $this->insertPayment($invoice, '10000.00', '2026-12-20', $cashier);
        Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);

        $this->record2307($cashier, $deal, '2026-12-21')
            ->assertOk()
            ->assertJsonPath('status', 'paid')
            ->assertJsonPath('cert_2307_status', 'received')
            ->assertJsonPath('cert_2307_received_on', '2026-12-21')
            ->assertJsonPath('aging', null);

        // v7.2: a paid invoice leaves Collection ready; the head closes the deal.
        $this->assertSame('ready', $this->stageStatus($deal));
        $this->assertSame('active', $deal->fresh()->status);
        Event::assertNotDispatched(DealStageCompleted::class);
        $this->closeDeal($deal);

        $stage = $deal->stages()->where('stage', 'collection')->firstOrFail();
        $this->assertSame('done', $stage->status);
        $this->assertNotNull($stage->completed_at);
        $this->assertSame('completed', $deal->fresh()->status);
        // MySQL JSON columns do not keep key order.
        $this->assertEquals(
            ['received_on' => '2026-12-21', 'status' => 'paid'],
            $this->event($deal, 'collection.2307_received')->payload,
        );
        $this->event($deal, 'collection.completed');
        Event::assertDispatchedTimes(DealStageCompleted::class, 1);
        Event::assertDispatched(DealStageCompleted::class, fn (DealStageCompleted $e): bool => $e->stage->stage === 'collection'
            && $e->eventType === 'stage.moved');
    }

    public function test_ac277_ac17_last_payment_readies_a_deal_without_withholding(): void
    {
        $cashier = $this->cashier();
        $deal = $this->deal();
        $this->invoice($deal, '1000.00');
        Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);

        $this->pay($cashier, $deal, $this->paymentData(['amount' => '400.00']))
            ->assertCreated()
            ->assertJsonPath('collection.status', 'partial');
        $this->pay($cashier, $deal, $this->paymentData(['amount' => '600.00']))
            ->assertCreated()
            ->assertJsonPath('collection.status', 'paid')
            ->assertJsonPath('collection.cert_2307_status', 'not_required');

        $this->assertSame('ready', $this->stageStatus($deal));
        $this->closeDeal($deal);
        $this->assertSame('done', $this->stageStatus($deal));
        $this->assertSame('completed', $deal->fresh()->status);
        $this->event($deal, 'collection.completed');
        Event::assertDispatchedTimes(DealStageCompleted::class, 1);

        $other = $this->deal();
        $this->invoice($other, '1000.00');
        $this->record2307($cashier, $other)
            ->assertUnprocessable()
            ->assertJsonPath('check_name', 'Certificate2307');
    }

    public function test_ac278_a_second_2307_is_refused(): void
    {
        $cashier = $this->cashier();
        $deal = $this->deal();
        $invoice = $this->invoice($deal, '1000.00', '10.00');
        DB::table('sales_invoices')->where('invoice_id', $invoice->invoice_id)->update(['cert_2307_received_on' => '2026-12-10']);

        $this->record2307($cashier, $deal)
            ->assertUnprocessable()
            ->assertJsonPath('check_name', 'Certificate2307');

        $this->assertSame('2026-12-10', DB::table('sales_invoices')->where('invoice_id', $invoice->invoice_id)->value('cert_2307_received_on'));
        $this->assertSame('in_progress', $this->stageStatus($deal));
    }

    public function test_ac279_a_deal_without_an_invoice(): void
    {
        $cashier = $this->cashier();
        $deal = $this->deal();

        $this->pay($cashier, $deal, $this->paymentData())
            ->assertUnprocessable()
            ->assertJsonPath('check_name', 'InvoiceExists');
        $this->actingAs($cashier, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/collection")
            ->assertNotFound();

        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame('collection', $this->event($deal, 'check.failed')->stage);
    }

    public function test_ac278_ac279_checks_answer_before_the_stage_guard(): void
    {
        $cashier = $this->cashier();

        $ready = $this->deal('ready');
        $invoice = $this->invoice($ready, '1000.00', '10.00');
        DB::table('sales_invoices')->where('invoice_id', $invoice->invoice_id)->update(['cert_2307_received_on' => '2026-12-10']);

        $this->record2307($cashier, $ready)
            ->assertUnprocessable()
            ->assertJsonPath('check_name', 'Certificate2307');

        $notStarted = $this->deal('not_started');

        $this->pay($cashier, $notStarted, $this->paymentData())
            ->assertUnprocessable()
            ->assertJsonPath('check_name', 'InvoiceExists');

        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_ac280_due_date_and_aging_follow_the_si_date_and_term(): void
    {
        $viewer = $this->actor('employee');
        $termDeal = $this->deal(owner: $viewer);
        $this->invoice($termDeal, '1000.00', term: '30 DAYS TERMS');
        $codDeal = $this->deal(owner: $viewer);
        $this->invoice($codDeal, '1000.00', term: 'CASH/COD');

        $this->actingAs($viewer, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$termDeal->deal_id}/collection")
            ->assertOk()
            ->assertJsonPath('payment_term', '30 DAYS TERMS')
            ->assertJsonPath('due_date', '2026-12-31')
            ->assertJsonPath('aging', '10 DAYS BEFORE DUE');

        $rows = collect($this->actingAs($viewer, 'sanctum')
            ->getJson('/api/v1/order-tracking/reports/unpaid?as_of=2027-01-05')
            ->assertOk()
            ->json('data'))->keyBy('deal_id');
        $this->assertSame('2026-12-31', $rows[$termDeal->deal_id]['due_date']);
        $this->assertSame('5 DAYS OVERDUE', $rows[$termDeal->deal_id]['aging']);
        $this->assertSame('2026-12-01', $rows[$codDeal->deal_id]['due_date']);
        $this->assertSame('35 DAYS OVERDUE', $rows[$codDeal->deal_id]['aging']);

        $this->actingAs($viewer, 'sanctum')
            ->getJson('/api/v1/order-tracking/reports/unpaid?as_of=2026-12-31')
            ->assertOk()
            ->assertJsonPath('data.1.aging', 'DUE TODAY');
    }

    public function test_ac281_collection_lists_payments_newest_first(): void
    {
        $cashier = $this->cashier();
        $deal = $this->deal();
        $invoice = $this->invoice($deal, '1000.00');
        $first = $this->insertPayment($invoice, '100.00', '2026-12-05', $cashier);
        $latest = $this->insertPayment($invoice, '100.00', '2026-12-15', $cashier);
        $middle = $this->insertPayment($invoice, '100.00', '2026-12-10', $cashier);

        $response = $this->actingAs($cashier, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/collection")
            ->assertOk();

        $this->assertSame(self::COLLECTION_KEYS, array_keys($response->json()));
        $this->assertSame([$latest, $middle, $first], array_column($response->json('payments'), 'payment_id'));
        $this->assertSame(self::PAYMENT_KEYS, array_keys($response->json('payments.0')));
        $this->assertSame('2026-12-15', $response->json('latest_payment_date'));
        $this->assertSame('300.00', $response->json('paid_amount'));
        $this->assertSame('700.00', $response->json('unpaid_amount'));

        $this->actingAs($this->actor('employee'), 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/collection")
            ->assertForbidden();
    }

    public function test_ac282_ac95_unpaid_report_lists_visible_unpaid_invoices_oldest_due_first(): void
    {
        $viewer = $this->actor('employee');
        $cashier = $this->cashier();

        $paidDeal = $this->deal(owner: $viewer);
        $paid = $this->invoice($paidDeal, '1000.00');
        $this->insertPayment($paid, '1000.00', '2026-12-05', $cashier);

        $partialDeal = $this->deal(owner: $viewer);
        $partial = $this->invoice($partialDeal, '1000.00', '10.00', '30 DAYS TERMS');
        $this->insertPayment($partial, '1000.00', '2026-12-06', $cashier, 'Waiting for 2307');

        $unpaidDeal = $this->deal(owner: $viewer);
        $this->invoice($unpaidDeal, '500.00', term: 'CASH/COD');

        $cancelled = $this->deal(owner: $viewer);
        $cancelled->update(['status' => 'cancelled']);
        $this->invoice($cancelled, '500.00');

        $hidden = $this->deal();
        $this->invoice($hidden, '500.00');

        $response = $this->actingAs($viewer, 'sanctum')
            ->getJson('/api/v1/order-tracking/reports/unpaid')
            ->assertOk();

        $this->assertSame([$unpaidDeal->deal_id, $partialDeal->deal_id], array_column($response->json('data'), 'deal_id'));
        $this->assertSame([
            'deal_id', 'deal_number', 'customer', 'status', 'invoice_number', 'document_type', 'dr_number', 'sales_date',
            'credit_term', 'due_date', 'credit_amount', 'paid', 'unpaid', 'salesman', 'remarks', 'cert_2307_status', 'aging',
        ], array_keys($response->json('data.0')));

        $row = $response->json('data.1');
        $this->assertSame('Collection Client', $row['customer']);
        $this->assertSame('partial', $row['status']);
        $this->assertSame('si', $row['document_type']);
        $this->assertSame('2026-12-01', $row['sales_date']);
        $this->assertSame('30 DAYS TERMS', $row['credit_term']);
        $this->assertSame('1000.00', $row['credit_amount']);
        $this->assertSame('1000.00', $row['paid']);
        $this->assertSame('0.00', $row['unpaid']);
        $this->assertSame('Collection Agent', $row['salesman']);
        $this->assertSame('Waiting for 2307', $row['remarks']);
        $this->assertSame('pending', $row['cert_2307_status']);
        $this->assertSame('unpaid', $response->json('data.0.status'));
    }

    private function closeDeal(Deal $deal): void
    {
        $this->actingAs($this->stageHead('collection'), 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/stages/collection/move")
            ->assertOk()
            ->assertJsonPath('next_stage', null);
    }

    private function pay(User $actor, Deal $deal, array $data): TestResponse
    {
        return $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/payments", $data);
    }

    private function record2307(User $actor, Deal $deal, string $receivedOn = '2026-12-21'): TestResponse
    {
        return $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/collection/2307", ['received_on' => $receivedOn]);
    }

    private function paymentData(array $override = []): array
    {
        return array_merge([
            'amount' => '100.00',
            'payment_mode_id' => $this->modeId('cash'),
            'paid_at' => '2026-12-20',
        ], $override);
    }

    private function modeId(string $name): int
    {
        return (int) DB::table('payment_modes')->where('name', $name)->value('id');
    }

    public function test_ac290_unpaid_report_downloads_as_csv(): void
    {
        $viewer = $this->actor('employee');
        $first = $this->deal(owner: $viewer);
        $this->invoice($first, '500.00', term: 'CASH/COD');
        $this->invoice($this->deal(owner: $viewer), '700.00');

        $json = $this->actingAs($viewer, 'sanctum')
            ->getJson('/api/v1/order-tracking/reports/unpaid?as_of=2026-12-31')
            ->json('data');
        $response = $this->actingAs($viewer, 'sanctum')
            ->get('/api/v1/order-tracking/reports/unpaid?as_of=2026-12-31&format=csv')
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=unpaid-report-2026-12-31.csv');
        $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));

        $rows = array_map('str_getcsv', explode("\n", trim($response->getContent())));
        $this->assertSame(array_keys($json[0]), $rows[0]);
        $this->assertCount(3, $rows);
        $this->assertSame(array_column($json, 'deal_id'), array_map('intval', array_column(array_slice($rows, 1), 0)));
        $this->assertSame('500.00', array_combine($rows[0], $rows[1])['credit_amount']);
    }

    public function test_ac292_unpaid_report_refuses_other_formats(): void
    {
        $this->actingAs($this->actor('employee'), 'sanctum')
            ->getJson('/api/v1/order-tracking/reports/unpaid?format=pdf')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['format']);
    }

    private function actor(string $roleName): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $roleName)->value('role_id'),
            'status' => 'active',
        ]);
    }

    private function cashier(): User
    {
        $actor = $this->actor('employee');
        StageAssignment::create(['user_id' => $actor->id, 'stage' => 'collection']);

        return $this->handleStage($actor, 'collection');
    }

    private function deal(string $collectionStatus = 'in_progress', ?User $owner = null): Deal
    {
        $deal = Deal::create([
            'deal_number' => 'Collection Deal '.uniqid(),
            'bitrix_client_ref' => 'collection-client-'.uniqid(),
            'client_name' => 'Collection Client',
            'sales_agent' => 'Collection Agent',
            'sales_owner_user_id' => $owner?->id,
            'status' => 'active',
            'imported_at' => now(),
        ]);

        $deal->stages()->createMany([
            ['stage' => 'accounting', 'status' => 'done'],
            ['stage' => 'purchasing', 'status' => 'done'],
            ['stage' => 'inventory', 'status' => 'done'],
            ['stage' => 'technical', 'status' => 'not_required'],
            ['stage' => 'invoice', 'status' => 'done'],
            ['stage' => 'delivery', 'status' => 'done'],
            ['stage' => 'collection', 'status' => $collectionStatus],
        ]);

        return $deal;
    }

    private function invoice(Deal $deal, string $total, string $withholding = '0.00', ?string $term = null): object
    {
        $invoiceId = DB::table('sales_invoices')->insertGetId([
            'invoice_number' => 'SI-COLLECTION-'.$deal->deal_id,
            'document_type' => 'si',
            'deal_id' => $deal->deal_id,
            'si_date' => '2026-12-01',
            'payment_mode_id' => $this->modeId('cash'),
            'payment_term_id' => $term === null ? null : DB::table('payment_terms')->where('name', $term)->where('type', 'client')->value('id'),
            'vat_type_id' => DB::table('vat_types')->where('name', 'inclusive')->value('id'),
            'sale_category' => 'products',
            'gross' => $total,
            'vat_amount' => '0.00',
            'net' => $total,
            'withholding_amount' => $withholding,
            'total' => $total,
            'gross_profit' => '0.00',
            'status' => 'issued',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'invoice_id');

        return DB::table('sales_invoices')->where('invoice_id', $invoiceId)->first();
    }

    private function insertPayment(object $invoice, string $amount, string $paidAt, User $by, ?string $remarks = null): int
    {
        return (int) DB::table('payments')->insertGetId([
            'invoice_id' => $invoice->invoice_id,
            'deal_id' => $invoice->deal_id,
            'payment_mode_id' => $this->modeId('cash'),
            'amount' => $amount,
            'paid_at' => $paidAt,
            'remarks' => $remarks,
            'recorded_by' => $by->id,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'payment_id');
    }

    private function stageStatus(Deal $deal): string
    {
        return $deal->stages()->where('stage', 'collection')->value('status');
    }

    private function event(Deal $deal, string $type): StageEvent
    {
        return StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('event_type', $type)
            ->latest('event_id')
            ->firstOrFail();
    }
}
