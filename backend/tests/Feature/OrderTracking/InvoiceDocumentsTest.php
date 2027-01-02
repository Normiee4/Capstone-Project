<?php

namespace Tests\Feature\OrderTracking;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\Product;
use App\Models\OrderTracking\StageAssignment;
use App\Models\OrderTracking\Supplier;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\OrderTrackingLookupSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InvoiceDocumentsTest extends TestCase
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

    public function test_ac248_a_sales_invoice_is_issued_with_a_delivery_receipt(): void
    {
        $actor = $this->invoiceActor();
        $deal = $this->invoiceReadyDeal($actor);

        $response = $this->issue($actor, $deal, [
            'document_type' => 'si',
            'invoice_number' => 'SI-AC248',
        ])->assertCreated();

        $this->assertSame('si', $response->json('document_type'));
        $this->assertSame('SI-AC248', $response->json('invoice_number'));
        $this->assertSame('DR-0000001', $response->json('dr_number'));
        $this->assertSame('ready', $response->json('stages.invoice'));

        $invoice = DB::table('sales_invoices')->where('deal_id', $deal->deal_id)->sole();
        $this->assertSame('si', $invoice->document_type);
        $receipt = DB::table('delivery_receipts')->where('deal_id', $deal->deal_id)->sole();
        $this->assertSame('DR-0000001', $receipt->dr_number);
        $this->assertSame($invoice->invoice_id, (int) $receipt->invoice_id);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}")
            ->assertOk()
            ->assertJsonPath('data.sales_invoice.document_type', 'si')
            ->assertJsonPath('data.sales_invoice.dr_number', 'DR-0000001');

        // No document_type means a sales invoice.
        $second = $this->invoiceReadyDeal($actor);
        $this->issue($actor, $second, ['invoice_number' => 'SI-AC248-B'])
            ->assertCreated()
            ->assertJson(['document_type' => 'si', 'dr_number' => 'DR-0000002']);
    }

    public function test_ac249_a_warranty_receipt_gets_a_generated_number_and_no_dr(): void
    {
        $actor = $this->invoiceActor();
        $deal = $this->invoiceReadyDeal($actor);

        $this->issue($actor, $deal, ['document_type' => 'wr', 'invoice_number' => 'TYPED-1'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('invoice_number');
        $this->assertSame(0, DB::table('sales_invoices')->count());

        $response = $this->issue($actor, $deal, ['document_type' => 'wr'])->assertCreated();

        $this->assertSame('wr', $response->json('document_type'));
        $this->assertSame('WR1-000001', $response->json('invoice_number'));
        $this->assertNull($response->json('dr_number'));
        $this->assertSame('wr', DB::table('sales_invoices')->where('deal_id', $deal->deal_id)->value('document_type'));
        $this->assertSame(0, DB::table('delivery_receipts')->count());
        $this->assertSame('wr', DB::table('stage_events')
            ->where('deal_id', $deal->deal_id)
            ->where('event_type', 'invoice.issued')
            ->get()
            ->map(fn ($event) => json_decode($event->payload, true)['document_type'] ?? null)
            ->sole());
    }

    public function test_ac250_numbers_continue_from_the_highest_used(): void
    {
        $actor = $this->invoiceActor();
        $old = $this->invoiceReadyDeal($actor);
        $oldInvoice = $this->insertInvoice($old, 'SI-OLD', 'si');
        DB::table('delivery_receipts')->insert([
            'dr_number' => 'DR-0000041',
            'deal_id' => $old->deal_id,
            'invoice_id' => $oldInvoice,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->insertInvoice($this->invoiceReadyDeal($actor), 'WR1-000007', 'wr');

        $numbers = [];
        foreach (['si', 'si', 'wr', 'wr'] as $index => $type) {
            $deal = $this->invoiceReadyDeal($actor);
            $body = ['document_type' => $type];
            if ($type === 'si') {
                $body['invoice_number'] = 'SI-AC250-'.$index;
            }
            $response = $this->issue($actor, $deal, $body)->assertCreated();
            $numbers[] = $type === 'si' ? $response->json('dr_number') : $response->json('invoice_number');
        }

        $this->assertSame(['DR-0000042', 'DR-0000043', 'WR1-000008', 'WR1-000009'], $numbers);
    }

    public function test_ac251_an_unknown_document_type_writes_nothing(): void
    {
        $actor = $this->invoiceActor();
        $deal = $this->invoiceReadyDeal($actor);

        $this->issue($actor, $deal, ['document_type' => 'receipt', 'invoice_number' => 'SI-AC251'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('document_type');

        $this->assertSame(0, DB::table('sales_invoices')->count());
        $this->assertSame('in_progress', $deal->stages()->where('stage', 'invoice')->value('status'));
    }

    public function test_ac252_sales_invoice_and_delivery_receipt_documents(): void
    {
        $actor = $this->invoiceActor();
        $deal = $this->invoiceReadyDeal($actor, withSerials: true);
        $this->issue($actor, $deal, ['invoice_number' => 'SI-AC252'])->assertCreated();

        $invoice = $this->document($actor, $deal, 'sales-invoice')->assertOk();

        $this->assertSame(
            ['document_type', 'number', 'date', 'invoice_number', 'dr_number', 'deal_id', 'deal_number', 'sale_remark', 'client', 'sales_agent', 'terms', 'payment_mode', 'items', 'totals'],
            array_keys($invoice->json()),
        );
        $this->assertSame('sales-invoice', $invoice->json('document_type'));
        $this->assertSame('SI-AC252', $invoice->json('number'));
        $this->assertSame('2026-12-21', $invoice->json('date'));
        $this->assertSame('DR-0000001', $invoice->json('dr_number'));
        $this->assertSame('D#54899 VAT INC - 30 DAYS TERMS', $invoice->json('sale_remark'));
        $this->assertSame([
            'name' => 'Synthetic Client Corp',
            'contact' => 'Synthetic Contact',
            'phone' => '0000-000',
            'email' => 'client@example.test',
            'address' => '1 Synthetic Street',
            'tin' => null,
        ], $invoice->json('client'));
        $this->assertSame('Synthetic Agent', $invoice->json('sales_agent'));
        $this->assertSame('30 DAYS TERMS', $invoice->json('terms'));
        $this->assertSame('cash', $invoice->json('payment_mode'));
        $this->assertSame([[
            'line_no' => 1,
            'item_code' => 'TSTGEN-0001',
            'description' => 'Document Synthetic Unit',
            'quantity' => 2,
            'serials' => ['SN-DOC-A', 'SN-DOC-B'],
            'unit_price' => '100.00',
            'amount' => '200.00',
        ]], $invoice->json('items'));
        $this->assertSame([
            'vatable_sales' => '178.57',
            'vat_amount' => '21.43',
            'zero_rated_sales' => '0.00',
            'vat_exempt_sales' => '0.00',
            'total_sales' => '200.00',
            'less_vat' => '21.43',
            'net_of_vat' => '178.57',
            'withholding_amount' => '1.79',
            'amount_due' => '198.21',
        ], $invoice->json('totals'));

        $receipt = $this->document($actor, $deal, 'delivery-receipt')->assertOk();
        $this->assertSame('delivery-receipt', $receipt->json('document_type'));
        $this->assertSame('DR-0000001', $receipt->json('number'));
        $this->assertSame('SI-AC252', $receipt->json('invoice_number'));
        $this->assertSame($invoice->json('sale_remark'), $receipt->json('sale_remark'));
        $this->assertSame(
            ['line_no', 'item_code', 'description', 'quantity', 'serials'],
            array_keys($receipt->json('items.0')),
        );
        $this->assertNull($receipt->json('totals'));
    }

    public function test_ac253_warranty_receipt_totals_follow_the_old_print(): void
    {
        $actor = $this->invoiceActor();
        $deal = $this->invoiceReadyDeal($actor);
        $this->issue($actor, $deal, ['document_type' => 'wr'])->assertCreated();

        $response = $this->document($actor, $deal, 'warranty-receipt')->assertOk();

        $this->assertSame('warranty-receipt', $response->json('document_type'));
        $this->assertSame('WR1-000001', $response->json('number'));
        $this->assertNull($response->json('dr_number'));
        $this->assertSame('100.00', $response->json('items.0.unit_price'));
        $this->assertSame([
            'grand_total' => '178.57',
            'less_vat' => '21.43',
            'payable' => '200.00',
            'withholding_amount' => '1.79',
            'amount_due' => '198.21',
        ], $response->json('totals'));
    }

    public function test_ac254_tax_type_sets_the_sales_columns_and_remark(): void
    {
        $actor = $this->invoiceActor();
        $zeroRated = $this->invoiceReadyDeal($actor);
        $this->issue($actor, $zeroRated, [
            ...$this->selections('zero-rated'),
            'invoice_number' => 'SI-AC254',
        ])->assertCreated();

        $response = $this->document($actor, $zeroRated, 'sales-invoice')->assertOk();

        $this->assertSame('0.00', $response->json('totals.vatable_sales'));
        $this->assertSame('200.00', $response->json('totals.zero_rated_sales'));
        $this->assertSame('0.00', $response->json('totals.vat_amount'));
        $this->assertSame('D#54899 ZERO RATED - 30 DAYS TERMS', $response->json('sale_remark'));
    }

    public function test_ac255_missing_documents_return_404(): void
    {
        $actor = $this->invoiceActor();
        $none = $this->invoiceReadyDeal($actor);
        $warranty = $this->invoiceReadyDeal($actor);
        $this->issue($actor, $warranty, ['document_type' => 'wr'])->assertCreated();
        $invoiced = $this->invoiceReadyDeal($actor);
        $this->issue($actor, $invoiced, ['invoice_number' => 'SI-AC255'])->assertCreated();

        $this->document($actor, $none, 'sales-invoice')->assertNotFound();
        $this->document($actor, $warranty, 'sales-invoice')->assertNotFound();
        $this->document($actor, $warranty, 'delivery-receipt')->assertNotFound();
        $this->document($actor, $invoiced, 'warranty-receipt')->assertNotFound();
        $this->document($actor, $invoiced, 'packing-list')->assertNotFound();
    }

    public function test_ac256_documents_need_deal_view_access(): void
    {
        $actor = $this->invoiceActor();
        $sales = $this->actor('employee');
        $deal = $this->invoiceReadyDeal($actor);
        $deal->forceFill(['sales_owner_user_id' => $sales->id])->save();
        $this->issue($actor, $deal, ['invoice_number' => 'SI-AC256'])->assertCreated();
        $url = "/api/v1/order-tracking/deals/{$deal->deal_id}/documents/sales-invoice";

        $this->app['auth']->forgetGuards();
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->actor('employee'), 'sanctum')->getJson($url)->assertForbidden();
        $this->actingAs($sales, 'sanctum')->getJson($url)->assertOk();
    }

    private function issue(User $actor, Deal $deal, array $body)
    {
        return $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/invoice/issue", [
                ...$this->selections(),
                'si_date' => '2026-12-21',
                ...$body,
            ]);
    }

    private function document(User $actor, Deal $deal, string $type)
    {
        return $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/documents/{$type}");
    }

    private function selections(string $vatType = 'inclusive'): array
    {
        return [
            'payment_mode_id' => (int) DB::table('payment_modes')->where('name', 'cash')->value('id'),
            'payment_term_id' => (int) DB::table('payment_terms')
                ->where('name', '30 DAYS TERMS')
                ->where('type', 'client')
                ->value('id'),
            'vat_type_id' => (int) DB::table('vat_types')->where('name', $vatType)->value('id'),
            'sale_category' => 'products',
            'is_government' => false,
        ];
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

    /**
     * An approved deal with Inventory done and Invoicing in progress, one item
     * of two units, and a received PO line.
     */
    private function invoiceReadyDeal(User $actor, bool $withSerials = false): Deal
    {
        $deal = Deal::create([
            'deal_number' => 'Deal # 54899',
            'bitrix_client_ref' => 'document-client-'.uniqid(),
            'client_name' => 'Synthetic Client Corp',
            'client_contact' => 'Synthetic Contact',
            'client_phone' => '0000-000',
            'client_email' => 'client@example.test',
            'client_address' => '1 Synthetic Street',
            'sales_agent' => 'Synthetic Agent',
            'status' => 'active',
            'imported_at' => now(),
        ]);
        // deal_number is unique: the remark reads only the first number.
        $deal->forceFill(['deal_number' => 'Deal # 54899 / '.$deal->deal_id])->save();

        $deal->stages()->createMany([
            ['stage' => 'lead_crm', 'status' => 'done'],
            ['stage' => 'accounting', 'status' => 'done'],
            ['stage' => 'purchasing', 'status' => 'done'],
            ['stage' => 'inventory', 'status' => 'done'],
            ['stage' => 'technical', 'status' => 'not_required'],
            ['stage' => 'invoice', 'status' => 'in_progress'],
            ['stage' => 'delivery', 'status' => 'not_started'],
            ['stage' => 'collection', 'status' => 'not_started'],
        ]);

        DB::table('deal_reviews')->insert([
            'deal_id' => $deal->deal_id,
            'validated_by' => $actor->id,
            'validated_at' => now(),
            'approved_by' => $actor->id,
            'approved_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $item = $deal->items()->create([
            'product_name' => 'Document Synthetic Unit',
            'quantity' => 2,
            'unit_price' => '100.00',
        ]);

        $product = Product::query()->where('item_code', 'TSTGEN-0001')->first()
            ?? $this->product('Document Synthetic Unit', 'TSTGEN-0001');
        $supplier = Supplier::query()->first() ?? $this->supplier();

        $po = $deal->purchaseOrders()->create([
            'po_number' => 'PO-DOC-'.$deal->deal_id,
            'source_type' => 'customer_order',
            'supplier_id' => $supplier->supplier_id,
            'status' => 'received',
        ]);
        $poItem = $po->items()->create([
            'deal_item_id' => $item->deal_item_id,
            'product_id' => $product->product_id,
            'description' => $item->product_name,
            'quantity_ordered' => 2,
            'unit_cost' => '50.00',
            'total' => '100.00',
            'quantity_received' => 2,
        ]);

        if ($withSerials) {
            $rrId = DB::table('receiving_reports')->insertGetId([
                'rr_number' => 'RR-DOC-'.$deal->deal_id,
                'po_id' => $po->po_id,
                'status' => 'posted',
                'posted_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ], 'rr_id');
            $rrItemId = DB::table('receiving_report_items')->insertGetId([
                'rr_id' => $rrId,
                'po_item_id' => $poItem->po_item_id,
                'quantity_received' => 2,
                'unit_cost' => '50.00',
                'total' => '100.00',
                'created_at' => now(),
                'updated_at' => now(),
            ], 'rr_item_id');
            foreach (['SN-DOC-B', 'SN-DOC-A'] as $serial) {
                DB::table('item_serials')->insert([
                    'serial_number' => $serial,
                    'rr_item_id' => $rrItemId,
                    'deal_id' => $deal->deal_id,
                    'po_id' => $po->po_id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return $deal;
    }

    private function insertInvoice(Deal $deal, string $number, string $type): int
    {
        return DB::table('sales_invoices')->insertGetId([
            'invoice_number' => $number,
            'document_type' => $type,
            'deal_id' => $deal->deal_id,
            'si_date' => '2026-12-14',
            'vat_type_id' => DB::table('vat_types')->where('name', 'inclusive')->value('id'),
            'gross' => '200.00',
            'vat_amount' => '21.43',
            'net' => '178.57',
            'withholding_amount' => '1.79',
            'total' => '198.21',
            'gross_profit' => '100.00',
            'status' => 'issued',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'invoice_id');
    }
}
