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
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InvoiceStageTest extends TestCase
{
    use CreatesCatalog;
    use HandlesDeals;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);
    }

    public function test_ac151_approved_deal_preview_shape_and_read_only(): void
    {
        $this->assertSalesInvoiceSchemaExists();
        $actor = $this->invoiceActor();
        $deal = $this->deal('done', 'in_progress');
        $item = $this->dealItem($deal);
        $this->approvedReview($deal, $actor);

        $beforeStages = $this->stageSnapshot($deal);
        $beforeEvents = StageEvent::query()->where('deal_id', $deal->deal_id)->count();
        $beforeInvoiceCount = DB::table('sales_invoices')->where('deal_id', $deal->deal_id)->count();
        Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/invoice/preview", $this->selections())
            ->assertOk();

        $this->assertSame(
            ['deal_id', 'deal_number', 'payment_mode_id', 'payment_term_id', 'vat_type_id', 'sale_category', 'is_government', 'withholding_2307_rate_id', 'gross', 'vat_amount', 'net', 'withholding_amount', 'total', 'gross_profit', 'items'],
            array_keys($response->json()),
        );
        $this->assertSame($deal->deal_id, $response->json('deal_id'));
        $this->assertSame($deal->deal_number, $response->json('deal_number'));
        $this->assertSame('200.00', $response->json('gross'));
        $this->assertSame('21.43', $response->json('vat_amount'));
        $this->assertSame('178.57', $response->json('net'));
        $this->assertSame('1.79', $response->json('withholding_amount'));
        $this->assertSame('198.21', $response->json('total'));
        $this->assertSame('200.00', $response->json('gross_profit'));
        $this->assertSame(
            ['deal_item_id', 'product_name', 'quantity', 'unit_price', 'line_total'],
            array_keys($response->json('items.0')),
        );
        $this->assertSame($item->deal_item_id, $response->json('items.0.deal_item_id'));
        $this->assertSame('Invoice Synthetic Unit', $response->json('items.0.product_name'));
        $this->assertSame(2, $response->json('items.0.quantity'));
        $this->assertSame('100.00', $response->json('items.0.unit_price'));
        $this->assertSame('200.00', $response->json('items.0.line_total'));
        $this->assertEquals($beforeStages, $this->stageSnapshot($deal));
        $this->assertSame($beforeEvents, StageEvent::query()->where('deal_id', $deal->deal_id)->count());
        $this->assertSame($beforeInvoiceCount, DB::table('sales_invoices')->where('deal_id', $deal->deal_id)->count());
        Event::assertNotDispatched(TrackingActionCompleted::class);
        Event::assertNotDispatched(DealStageCompleted::class);
    }

    public function test_ac152_preview_computes_amounts_and_counts_received_po_cost_only(): void
    {
        $this->assertSalesInvoiceSchemaExists();
        $actor = $this->invoiceActor();
        $deal = $this->deal('done', 'in_progress');
        $item = $this->dealItem($deal);
        $this->approvedReview($deal, $actor);

        $this->directPo($deal, $item, 'received', 'AC152-RECEIVED', '50.00');
        $this->directPo($deal, $item, 'draft', 'AC152-DRAFT', '20.00');
        $this->directPo($deal, $item, 'superseded', 'AC152-SUPERSEDED', '30.00');
        $this->directPo($deal, $item, 'cancelled', 'AC152-CANCELLED', '40.00');

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/invoice/preview", $this->selections())
            ->assertOk();

        $this->assertSame('200.00', $response->json('gross'));
        $this->assertSame('21.43', $response->json('vat_amount'));
        $this->assertSame('178.57', $response->json('net'));
        $this->assertSame('1.79', $response->json('withholding_amount'));
        $this->assertSame('198.21', $response->json('total'));
        $this->assertSame('100.00', $response->json('gross_profit'));
        $this->assertSame(4, DB::table('purchase_orders')->where('deal_id', $deal->deal_id)->count());
    }

    public function test_ac153_issue_creates_invoice_and_makes_invoicing_ready(): void
    {
        $this->assertSalesInvoiceSchemaExists();
        $actor = $this->invoiceActor();
        $deal = $this->deal('done', 'in_progress');
        $item = $this->dealItem($deal);
        $this->approvedReview($deal, $actor);
        $this->directPo($deal, $item, 'received', 'AC153', '50.00');
        Event::fake([TrackingActionCompleted::class, DealStageCompleted::class]);
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:30:45'));

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/invoice/issue", [
                ...$this->selections(),
                'invoice_number' => 'SI-AC153-'.$deal->deal_id,
                'si_date' => '2026-12-14',
            ])
            ->assertCreated();

        $this->assertSame(
            ['deal_id', 'deal_number', 'payment_mode_id', 'payment_term_id', 'vat_type_id', 'sale_category', 'is_government', 'withholding_2307_rate_id', 'gross', 'vat_amount', 'net', 'withholding_amount', 'total', 'gross_profit', 'items', 'invoice_id', 'invoice_number', 'si_date', 'status', 'document_type', 'dr_number', 'stages'],
            array_keys($response->json()),
        );
        $this->assertSame($deal->deal_id, $response->json('deal_id'));
        $this->assertSame('SI-AC153-'.$deal->deal_id, $response->json('invoice_number'));
        $this->assertSame('2026-12-14', $response->json('si_date'));
        $this->assertSame('issued', $response->json('status'));
        $this->assertSame('si', $response->json('document_type'));
        $this->assertSame('DR-0000001', $response->json('dr_number'));
        $this->assertSame('ready', $response->json('stages.invoice'));
        $this->assertSame('not_started', $response->json('stages.delivery'));
        $this->assertSame('198.21', $response->json('total'));
        $this->assertSame('100.00', $response->json('gross_profit'));

        $invoice = DB::table('sales_invoices')->where('deal_id', $deal->deal_id)->first();
        $this->assertNotNull($invoice);
        $this->assertSame('SI-AC153-'.$deal->deal_id, $invoice->invoice_number);
        $this->assertSame('issued', $invoice->status);
        $this->assertSame('200.00', number_format((float) $invoice->gross, 2, '.', ''));
        $this->assertSame('21.43', number_format((float) $invoice->vat_amount, 2, '.', ''));
        $this->assertSame('178.57', number_format((float) $invoice->net, 2, '.', ''));
        $this->assertSame('1.79', number_format((float) $invoice->withholding_amount, 2, '.', ''));
        $this->assertSame('198.21', number_format((float) $invoice->total, 2, '.', ''));
        $this->assertSame('100.00', number_format((float) $invoice->gross_profit, 2, '.', ''));
        $this->assertSame(1, DB::table('sales_invoices')->where('deal_id', $deal->deal_id)->count());

        $invoiceStage = $deal->stages()->where('stage', 'invoice')->firstOrFail();
        $deliveryStage = $deal->stages()->where('stage', 'delivery')->firstOrFail();
        $this->assertSame('ready', $invoiceStage->status);
        $this->assertNull($invoiceStage->completed_at);
        $this->assertSame('not_started', $deliveryStage->status);
        $this->assertNull($deliveryStage->started_at);
        $this->assertNull($deliveryStage->completed_at);

        $event = StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'invoice')
            ->where('event_type', 'invoice.issued')
            ->firstOrFail();
        $this->assertEqualsCanonicalizing(
            ['invoice_id', 'invoice_number', 'si_date', 'total', 'document_type'],
            array_keys($event->payload),
        );
        $this->assertSame($invoice->invoice_id, $event->payload['invoice_id']);
        $this->assertSame('SI-AC153-'.$deal->deal_id, $event->payload['invoice_number']);
        $this->assertSame('2026-12-14', $event->payload['si_date']);
        $this->assertSame('198.21', $event->payload['total']);

        Event::assertDispatchedTimes(TrackingActionCompleted::class, 1);
        Event::assertNotDispatched(DealStageCompleted::class);
        Event::assertDispatched(TrackingActionCompleted::class, function (TrackingActionCompleted $event) use ($deal, $actor): bool {
            return $event->deal?->deal_id === $deal->deal_id
                && $event->stage === 'invoice'
                && $event->actor?->id === $actor->id
                && $event->eventType === 'invoice.issued';
        });
        Carbon::setTestNow();
    }

    public function test_ac154_missing_or_unapproved_review_rejects_issue(): void
    {
        $this->assertSalesInvoiceSchemaExists();

        foreach ([false, true] as $insertUnapprovedReview) {
            $actor = $this->invoiceActor();
            $deal = $this->deal('done', 'in_progress');
            $this->dealItem($deal);
            if ($insertUnapprovedReview) {
                $this->approvedReview($deal, $actor, false);
            }
            $before = $this->invoiceSnapshot($deal);

            $response = $this->actingAs($actor, 'sanctum')
                ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/invoice/issue", [
                    ...$this->selections(),
                    'invoice_number' => 'SI-AC154-'.$deal->deal_id,
                    'si_date' => '2026-12-14',
                ])
                ->assertUnprocessable();

            $this->assertSame('DealApproved', $response->json('check_name'));
            $this->assertNotEmpty($response->json('reason'));
            $this->assertSame(['check_name', 'reason'], array_keys($response->json()));
            $this->assertOnlyCheckFailedAdded($before, $deal);
            $this->assertSame(0, DB::table('sales_invoices')->where('deal_id', $deal->deal_id)->count());
            $this->assertSame(1, $this->failedCheckCount($deal, 'DealApproved'));
        }
    }

    public function test_ac155_inventory_not_done_rejects_issue(): void
    {
        $this->assertSalesInvoiceSchemaExists();
        $actor = $this->invoiceActor();
        $deal = $this->deal('partial', 'in_progress');
        $this->dealItem($deal);
        $this->approvedReview($deal, $actor);
        $before = $this->invoiceSnapshot($deal);

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/invoice/issue", [
                ...$this->selections(),
                'invoice_number' => 'SI-AC155-'.$deal->deal_id,
                'si_date' => '2026-12-14',
            ])
            ->assertUnprocessable();

        $this->assertSame('ItemsReceived', $response->json('check_name'));
        $this->assertNotEmpty($response->json('reason'));
        $this->assertSame(['check_name', 'reason'], array_keys($response->json()));
        $this->assertOnlyCheckFailedAdded($before, $deal);
        $this->assertSame(0, DB::table('sales_invoices')->where('deal_id', $deal->deal_id)->count());
        $this->assertSame(1, $this->failedCheckCount($deal, 'ItemsReceived'));
    }

    public function test_ac156_issue_again_rejects_double_invoicing(): void
    {
        $this->assertSalesInvoiceSchemaExists();
        $actor = $this->invoiceActor();
        $deal = $this->deal('done', 'in_progress');
        $item = $this->dealItem($deal);
        $this->approvedReview($deal, $actor);
        $this->directPo($deal, $item, 'received', 'AC156', '50.00');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/invoice/issue", [
                ...$this->selections(),
                'invoice_number' => 'SI-AC156-FIRST-'.$deal->deal_id,
                'si_date' => '2026-12-14',
            ])
            ->assertCreated();

        $before = $this->invoiceSnapshot($deal);
        $beforeInvoiceCount = DB::table('sales_invoices')->where('deal_id', $deal->deal_id)->count();

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/invoice/issue", [
                ...$this->selections(),
                'invoice_number' => 'SI-AC156-SECOND-'.$deal->deal_id,
                'si_date' => '2026-12-15',
            ])
            ->assertUnprocessable();

        $this->assertSame('NotInvoiced', $response->json('check_name'));
        $this->assertNotEmpty($response->json('reason'));
        $this->assertSame(['check_name', 'reason'], array_keys($response->json()));
        $this->assertOnlyCheckFailedAdded($before, $deal);
        $this->assertSame($beforeInvoiceCount, DB::table('sales_invoices')->where('deal_id', $deal->deal_id)->count());
        $this->assertSame(1, $this->failedCheckCount($deal, 'NotInvoiced'));
    }

    public function test_ac157_amounts_follow_the_current_items(): void
    {
        $actor = $this->invoiceActor();
        $deal = $this->deal('done', 'in_progress');
        $item = $this->dealItem($deal);
        $this->approvedReview($deal, $actor);
        $item->update(['unit_price' => '56.00']);

        $this->actingAs($actor, 'sanctum')
            ->postJson($this->url($deal, 'preview'), $this->selections())
            ->assertOk()
            ->assertJsonPath('gross', '112.00')
            ->assertJsonPath('total', '111.00');
    }

    public function test_ac06_preview_computes_amounts_from_the_selections(): void
    {
        $actor = $this->invoiceActor();

        foreach ([
            // unit price, VAT type, category, government, VAT, net, withholding, due
            ['56.00', 'inclusive', 'products', false, '12.00', '100.00', '1.00', '111.00'],
            ['56.00', 'inclusive', 'services', false, '12.00', '100.00', '2.00', '110.00'],
            ['500.00', 'zero-rated', 'products', false, '0.00', '1000.00', '10.00', '990.00'],
            ['56.00', 'inclusive', 'products', true, '12.00', '100.00', '6.00', '106.00'],
            ['56.00', 'inclusive', 'services', true, '12.00', '100.00', '6.00', '106.00'],
        ] as [$price, $vatType, $category, $government, $vat, $net, $withholding, $due]) {
            $deal = $this->deal('done', 'in_progress');
            $this->dealItem($deal)->update(['unit_price' => $price]);
            $this->approvedReview($deal, $actor);

            $this->actingAs($actor, 'sanctum')
                ->postJson($this->url($deal, 'preview'), [
                    ...$this->selections($vatType, $category, $government),
                    'total' => '1.00',
                ])
                ->assertOk()
                ->assertJsonPath('vat_amount', $vat)
                ->assertJsonPath('net', $net)
                ->assertJsonPath('withholding_amount', $withholding)
                ->assertJsonPath('total', $due)
                ->assertJsonPath('sale_category', $category)
                ->assertJsonPath('is_government', $government);
        }
    }

    public function test_ac204_a_missing_or_wrong_selection_stops_the_issue(): void
    {
        $actor = $this->invoiceActor();
        $supplierTerm = DB::table('payment_terms')->where('type', 'supplier')->value('id');
        $inactiveTerm = DB::table('payment_terms')->where('name', '60 DAYS TERMS')->value('id');
        DB::table('payment_terms')->where('id', $inactiveTerm)->update(['is_active' => false]);

        foreach ([
            ['payment_mode_id', null, 'PaymentMode'],
            ['payment_mode_id', 999999, 'PaymentMode'],
            ['payment_term_id', 999999, 'PaymentTerms'],
            ['payment_term_id', $supplierTerm, 'PaymentTerms'],
            ['payment_term_id', $inactiveTerm, 'PaymentTerms'],
            ['payment_term_id', 'soon', 'PaymentTerms'],
            ['vat_type_id', null, 'VatType'],
            ['vat_type_id', 999999, 'VatType'],
            ['sale_category', 'both', 'Withholding2307'],
            ['is_government', null, 'Withholding2307'],
        ] as [$key, $value, $check]) {
            $deal = $this->deal('done', 'in_progress');
            $this->dealItem($deal);
            $this->approvedReview($deal, $actor);
            $before = $this->invoiceSnapshot($deal);

            $this->actingAs($actor, 'sanctum')
                ->postJson($this->url($deal, 'issue'), [
                    ...$this->selections(),
                    $key => $value,
                    'invoice_number' => 'SI-AC204-'.$deal->deal_id,
                    'si_date' => '2026-12-20',
                ])
                ->assertUnprocessable()
                ->assertJsonPath('check_name', $check);

            $this->assertOnlyCheckFailedAdded($before, $deal);
            $this->assertSame(1, $this->failedCheckCount($deal, $check));
        }
    }

    public function test_ac43_a_client_term_is_optional(): void
    {
        $actor = $this->invoiceActor();
        $deal = $this->deal('done', 'in_progress');
        $this->dealItem($deal);
        $this->approvedReview($deal, $actor);

        $this->actingAs($actor, 'sanctum')
            ->postJson($this->url($deal, 'preview'), [...$this->selections(), 'payment_term_id' => null])
            ->assertOk()
            ->assertJsonPath('payment_term_id', null);
    }

    public function test_ac205_combinations_without_a_known_rule_are_refused(): void
    {
        $actor = $this->invoiceActor();

        foreach ([
            ['exempt', false, 'Withholding2307'],
            ['zero-rated', true, 'Government'],
        ] as [$vatType, $government, $check]) {
            $deal = $this->deal('done', 'in_progress');
            $this->dealItem($deal);
            $this->approvedReview($deal, $actor);

            $this->actingAs($actor, 'sanctum')
                ->postJson($this->url($deal, 'preview'), $this->selections($vatType, 'products', $government))
                ->assertUnprocessable()
                ->assertJsonPath('check_name', $check);
        }
    }

    public function test_ac201_service_only_deal_can_be_invoiced_without_receiving(): void
    {
        $actor = $this->invoiceActor();
        $deal = $this->deal('not_required', 'in_progress');
        $this->dealItem($deal);
        $this->approvedReview($deal, $actor);

        $this->actingAs($actor, 'sanctum')
            ->postJson($this->url($deal, 'preview'), $this->selections('inclusive', 'services'))
            ->assertOk()
            ->assertJsonPath('gross_profit', '200.00');
        $this->actingAs($actor, 'sanctum')
            ->postJson($this->url($deal, 'issue'), [
                ...$this->selections('inclusive', 'services'),
                'invoice_number' => 'SI-AC201',
                'si_date' => '2026-12-20',
            ])
            ->assertCreated()
            ->assertJsonPath('stages.invoice', 'ready')
            ->assertJsonPath('stages.delivery', 'not_started');
    }

    public function test_ac206_the_invoice_keeps_its_selections_and_the_deal_shows_it(): void
    {
        $actor = $this->invoiceActor();
        $deal = $this->deal('done', 'in_progress');
        $this->dealItem($deal);
        $this->approvedReview($deal, $actor);
        $selections = $this->selections('inclusive', 'services', true);

        $this->actingAs($actor, 'sanctum')
            ->postJson($this->url($deal, 'issue'), [
                ...$selections,
                'invoice_number' => 'SI-AC206',
                'si_date' => '2026-12-20',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('sales_invoices', ['deal_id' => $deal->deal_id, ...$selections]);
        $shown = $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}")
            ->assertOk()
            ->json('data.sales_invoice');
        $this->assertSame([
            'invoice_id', 'invoice_number', 'si_date', 'status',
            'payment_mode_id', 'payment_term_id', 'vat_type_id', 'sale_category', 'is_government',
            'gross', 'vat_amount', 'net', 'withholding_amount', 'total',
            'document_type', 'dr_number',
        ], array_keys($shown));
        $this->assertSame('SI-AC206', $shown['invoice_number']);
        $this->assertSame('si', $shown['document_type']);
        $this->assertSame('DR-0000001', $shown['dr_number']);
        $this->assertSame('2026-12-20', $shown['si_date']);
        $this->assertSame($selections['payment_mode_id'], $shown['payment_mode_id']);
        $this->assertTrue($shown['is_government']);
        $this->assertSame('200.00', $shown['gross']);
    }

    public function test_ac158_invalid_invoice_number_or_date_or_duplicate_number_writes_nothing(): void
    {
        $this->assertSalesInvoiceSchemaExists();
        $actor = $this->invoiceActor();
        $deal = $this->deal('done', 'in_progress');
        $this->dealItem($deal);
        $this->approvedReview($deal, $actor);
        $beforeStages = $this->stageSnapshot($deal);
        $beforeEvents = StageEvent::query()->where('deal_id', $deal->deal_id)->count();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/invoice/issue", [
                ...$this->selections(),
                'si_date' => '2026-12-14',
            ])
            ->assertUnprocessable();
        $this->assertEquals($beforeStages, $this->stageSnapshot($deal));
        $this->assertSame($beforeEvents, StageEvent::query()->where('deal_id', $deal->deal_id)->count());

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/invoice/issue", [
                ...$this->selections(),
                'invoice_number' => 'SI-AC158-BAD-DATE-'.$deal->deal_id,
                'si_date' => '14-12-2026',
            ])
            ->assertUnprocessable();
        $this->assertEquals($beforeStages, $this->stageSnapshot($deal));
        $this->assertSame($beforeEvents, StageEvent::query()->where('deal_id', $deal->deal_id)->count());

        $duplicateNumber = 'SI-AC158-DUPLICATE-'.$deal->deal_id;
        $this->insertInvoice($deal, $duplicateNumber);
        $beforeDuplicateCount = DB::table('sales_invoices')->count();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/invoice/issue", [
                ...$this->selections(),
                'invoice_number' => $duplicateNumber,
                'si_date' => '2026-12-14',
            ])
            ->assertUnprocessable();

        $this->assertEquals($beforeStages, $this->stageSnapshot($deal));
        $this->assertSame($beforeEvents, StageEvent::query()->where('deal_id', $deal->deal_id)->count());
        $this->assertSame($beforeDuplicateCount, DB::table('sales_invoices')->count());
    }

    public function test_ac159_authentication_assignment_and_active_stage_guards(): void
    {
        $this->assertSalesInvoiceSchemaExists();
        $deal = $this->deal('done', 'in_progress');
        $this->dealItem($deal);
        $before = $this->invoiceSnapshot($deal);

        $this->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/invoice/preview", $this->selections())
            ->assertUnauthorized();
        $this->assertEquals($before, $this->invoiceSnapshot($deal));

        $unassigned = $this->actor('employee');
        $this->actingAs($unassigned, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/invoice/issue", [
                ...$this->selections(),
                'invoice_number' => 'SI-AC159-'.$deal->deal_id,
                'si_date' => '2026-12-14',
            ])
            ->assertForbidden();
        $this->assertEquals($before, $this->invoiceSnapshot($deal));

        $actor = $this->invoiceActor();
        $deal->stages()->where('stage', 'invoice')->update([
            'status' => 'done',
            'started_at' => null,
            'completed_at' => now(),
        ]);
        $doneBefore = $this->invoiceSnapshot($deal);
        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/invoice/preview", $this->selections())
            ->assertForbidden();
        $this->assertEquals($doneBefore, $this->invoiceSnapshot($deal));
        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/invoice/issue", [
                ...$this->selections(),
                'invoice_number' => 'SI-AC159-DONE-'.$deal->deal_id,
                'si_date' => '2026-12-14',
            ])
            ->assertForbidden();
        $this->assertEquals($doneBefore, $this->invoiceSnapshot($deal));
        $this->assertSame(0, DB::table('sales_invoices')->where('deal_id', $deal->deal_id)->count());
    }

    public function test_ac160_preview_check_failure_is_read_only(): void
    {
        $this->assertSalesInvoiceSchemaExists();

        $missingActor = $this->invoiceActor();
        $missingDeal = $this->deal('done', 'in_progress');
        $this->dealItem($missingDeal);
        $before = $this->invoiceSnapshot($missingDeal);
        $this->actingAs($missingActor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$missingDeal->deal_id}/invoice/preview", $this->selections())
            ->assertUnprocessable()
            ->assertJsonPath('check_name', 'DealApproved');
        $this->assertEquals($before, $this->invoiceSnapshot($missingDeal));
        $this->assertSame(0, DB::table('sales_invoices')->where('deal_id', $missingDeal->deal_id)->count());

        $inventoryActor = $this->invoiceActor();
        $inventoryDeal = $this->deal('partial', 'in_progress');
        $this->dealItem($inventoryDeal);
        $this->approvedReview($inventoryDeal, $inventoryActor);
        $before = $this->invoiceSnapshot($inventoryDeal);
        $this->actingAs($inventoryActor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$inventoryDeal->deal_id}/invoice/preview", $this->selections())
            ->assertUnprocessable()
            ->assertJsonPath('check_name', 'ItemsReceived');
        $this->assertEquals($before, $this->invoiceSnapshot($inventoryDeal));
        $this->assertSame(0, DB::table('sales_invoices')->where('deal_id', $inventoryDeal->deal_id)->count());

        $invoiceActor = $this->invoiceActor();
        $invoiceDeal = $this->deal('done', 'in_progress');
        $this->dealItem($invoiceDeal);
        $this->approvedReview($invoiceDeal, $invoiceActor);
        $this->insertInvoice($invoiceDeal, 'SI-AC160-'.$invoiceDeal->deal_id);
        $before = $this->invoiceSnapshot($invoiceDeal);
        $this->actingAs($invoiceActor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$invoiceDeal->deal_id}/invoice/preview", $this->selections())
            ->assertUnprocessable()
            ->assertJsonPath('check_name', 'NotInvoiced');
        $this->assertEquals($before, $this->invoiceSnapshot($invoiceDeal));
        $this->assertSame(1, DB::table('sales_invoices')->where('deal_id', $invoiceDeal->deal_id)->count());
    }

    private function url(Deal $deal, string $action): string
    {
        return "/api/v1/order-tracking/deals/{$deal->deal_id}/invoice/{$action}";
    }

    private function selections(
        string $vatType = 'inclusive',
        string $saleCategory = 'products',
        bool $isGovernment = false,
    ): array {
        return [
            'payment_mode_id' => (int) DB::table('payment_modes')->where('name', 'cash')->value('id'),
            'payment_term_id' => (int) DB::table('payment_terms')
                ->where('name', '30 DAYS TERMS')
                ->where('type', 'client')
                ->value('id'),
            'vat_type_id' => (int) DB::table('vat_types')->where('name', $vatType)->value('id'),
            'sale_category' => $saleCategory,
            'is_government' => $isGovernment,
        ];
    }

    private function assertSalesInvoiceSchemaExists(): void
    {
        $this->assertTrue(Schema::hasTable('sales_invoices'), 'The sales_invoices table must exist.');
    }

    private function actor(string $roleName): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $roleName)->value('role_id'),
            'status' => 'active',
        ]);
    }

    private function invoiceActor(): User
    {
        $actor = $this->actor('employee');
        StageAssignment::create(['user_id' => $actor->id, 'stage' => 'invoice']);

        return $this->handleStage($actor, 'invoice');
    }

    private function deal(string $inventoryStatus, string $invoiceStatus): Deal
    {
        $deal = Deal::create([
            'deal_number' => 'Invoice Deal '.uniqid(),
            'bitrix_client_ref' => 'invoice-client-'.uniqid(),
            'status' => 'active',
            'imported_at' => now(),
        ]);

        $deal->stages()->createMany([
            ['stage' => 'accounting', 'status' => 'done'],
            ['stage' => 'purchasing', 'status' => 'done'],
            ['stage' => 'inventory', 'status' => $inventoryStatus],
            ['stage' => 'technical', 'status' => 'not_required'],
            ['stage' => 'invoice', 'status' => $invoiceStatus],
            ['stage' => 'delivery', 'status' => 'not_started'],
            ['stage' => 'collection', 'status' => 'not_started'],
        ]);

        return $deal;
    }

    private function dealItem(Deal $deal): object
    {
        return $deal->items()->create([
            'product_name' => 'Invoice Synthetic Unit',
            'quantity' => 2,
            'unit_price' => '100.00',
        ]);
    }

    private function approvedReview(Deal $deal, User $actor, bool $approved = true): object
    {
        $now = now();
        $reviewId = DB::table('deal_reviews')->insertGetId([
            'deal_id' => $deal->deal_id,
            'validated_by' => $actor->id,
            'validated_at' => $now,
            'approved_by' => $approved ? $actor->id : null,
            'approved_at' => $approved ? $now : null,
            'return_reason' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ], 'deal_review_id');

        return DB::table('deal_reviews')->where('deal_review_id', $reviewId)->first();
    }

    private function directPo(
        Deal $deal,
        object $item,
        string $status,
        string $suffix,
        string $unitCost,
    ): object {
        $po = $deal->purchaseOrders()->create([
            'po_number' => 'PO-'.$suffix.'-'.$deal->deal_id,
            'source_type' => 'customer_order',
            'supplier_id' => $this->supplier()->supplier_id,
            'payment_term_id' => DB::table('payment_terms')
                ->where('type', 'supplier')
                ->where('is_active', true)
                ->value('id'),
            'status' => $status,
        ]);

        $po->items()->create([
            'deal_item_id' => $item->deal_item_id,
            'product_id' => $this->product()->product_id,
            'description' => $item->product_name,
            'quantity_ordered' => $item->quantity,
            'unit_cost' => $unitCost,
            'total' => number_format($item->quantity * (float) $unitCost, 2, '.', ''),
        ]);

        return $po;
    }

    private function insertInvoice(Deal $deal, string $invoiceNumber): int
    {
        $now = now();

        return DB::table('sales_invoices')->insertGetId([
            'invoice_number' => $invoiceNumber,
            'deal_id' => $deal->deal_id,
            'si_date' => '2026-12-14',
            'vat_type_id' => DB::table('vat_types')->where('name', 'inclusive')->value('id'),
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
    }

    private function failedCheckCount(Deal $deal, string $checkName): int
    {
        return StageEvent::query()
            ->where('deal_id', $deal->deal_id)
            ->where('stage', 'invoice')
            ->where('event_type', 'check.failed')
            ->get()
            ->filter(fn (StageEvent $event): bool => ($event->payload['check_name'] ?? null) === $checkName)
            ->count();
    }

    private function invoiceSnapshot(Deal $deal): array
    {
        return [
            'stages' => DB::table('deal_stages')
                ->where('deal_id', $deal->deal_id)
                ->orderBy('deal_stage_id')
                ->get()
                ->toArray(),
            'events' => DB::table('stage_events')
                ->where('deal_id', $deal->deal_id)
                ->orderBy('event_id')
                ->get()
                ->toArray(),
            'invoices' => DB::table('sales_invoices')
                ->where('deal_id', $deal->deal_id)
                ->orderBy('invoice_id')
                ->get()
                ->toArray(),
        ];
    }

    private function assertOnlyCheckFailedAdded(array $before, Deal $deal): void
    {
        $after = $this->invoiceSnapshot($deal);

        $this->assertEquals($before['stages'], $after['stages']);
        $this->assertEquals($before['invoices'], $after['invoices']);
        $this->assertCount(count($before['events']) + 1, $after['events']);
        $added = array_pop($after['events']);
        $this->assertSame('check.failed', $added->event_type);
        $this->assertSame('invoice', $added->stage);
        $this->assertEquals($before['events'], $after['events']);
    }

    private function stageSnapshot(Deal $deal): array
    {
        return DB::table('deal_stages')
            ->where('deal_id', $deal->deal_id)
            ->orderBy('deal_stage_id')
            ->get()
            ->toArray();
    }
}
