<?php

namespace Tests\Feature\OrderTracking;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReceivingReportMigrationTest extends TestCase
{
    use CreatesCatalog;
    use DatabaseMigrations;

    private const MIGRATION = '2026_12_20_000004_rework_receiving_reports';

    public function test_ac225_existing_receiving_reports_survive_the_migration(): void
    {
        $migration = require database_path('migrations/'.self::MIGRATION.'.php');
        $migration->down();
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();
        $this->assertFalse(Schema::hasColumn('receiving_reports', 'posted_at'));

        $product = $this->product();
        $this->oldReceipt($product->product_id, 'in_progress', 'complete', 3, 'OLD-1');
        $this->oldReceipt($product->product_id, 'not_started', 'partial', 2, 'OLD-2');
        $this->oldReceipt($product->product_id, 'done', 'complete', 9, 'OLD-3');
        $this->oldReceipt(null, 'not_started', 'partial', 4, 'OLD-4');

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $this->assertSame(
            ['posted', 'partial', 'posted', 'partial'],
            DB::table('receiving_reports')->orderBy('rr_id')->pluck('status')->all(),
        );
        $this->assertSame(0, DB::table('receiving_reports')->whereNull('posted_at')->count());
        $this->assertEquals(
            ['37.50', '25.00', '112.50', '50.00'],
            DB::table('receiving_report_items')->orderBy('rr_item_id')->get()
                ->map(fn ($row): string => number_format((float) $row->total, 2, '.', ''))->all(),
        );
        $this->assertEquals(12.5, DB::table('receiving_report_items')->value('unit_cost'));
        $this->assertDatabaseCount('item_serials', 4);
        $this->assertSame(5, $product->refresh()->quantity_on_hand);

        DB::table('receiving_reports')->insert([
            'rr_number' => 'RR-ACTIVE',
            'po_id' => DB::table('purchase_orders')->value('po_id'),
            'status' => 'active',
        ]);
        $migration->down();
        $this->assertSame(
            ['complete', 'partial', 'complete', 'partial'],
            DB::table('receiving_reports')->orderBy('rr_id')->pluck('status')->all(),
        );
        $this->assertDatabaseCount('item_serials', 4);
        $migration->up();
        $this->assertSame(5, $product->refresh()->quantity_on_hand);
    }

    private function oldReceipt(?int $productId, string $delivery, string $status, int $quantity, string $serial): void
    {
        $dealId = DB::table('deals')->insertGetId([
            'deal_number' => 'Deal '.$serial,
            'bitrix_client_ref' => 'old-client',
            'status' => 'active',
            'imported_at' => now(),
        ], 'deal_id');
        DB::table('deal_stages')->insert(['deal_id' => $dealId, 'stage' => 'delivery', 'status' => $delivery]);
        $poId = DB::table('purchase_orders')->insertGetId([
            'deal_id' => $dealId,
            'po_number' => 'PO '.$serial,
            'source_type' => 'customer_order',
            'status' => 'received',
        ], 'po_id');
        $poItemId = DB::table('purchase_order_items')->insertGetId([
            'po_id' => $poId,
            'product_id' => $productId,
            'description' => 'Old item',
            'quantity_ordered' => 10,
            'unit_cost' => '12.50',
            'quantity_received' => $quantity,
        ], 'po_item_id');
        $rrId = DB::table('receiving_reports')->insertGetId([
            'rr_number' => 'RR '.$serial,
            'po_id' => $poId,
            'status' => $status,
            'created_at' => now(),
        ], 'rr_id');
        $rrItemId = DB::table('receiving_report_items')->insertGetId([
            'rr_id' => $rrId,
            'po_item_id' => $poItemId,
            'quantity_received' => $quantity,
        ], 'rr_item_id');
        DB::table('item_serials')->insert([
            'serial_number' => $serial,
            'rr_item_id' => $rrItemId,
            'deal_id' => $dealId,
            'po_id' => $poId,
        ]);
    }
}
