<?php

namespace Tests\Feature\OrderTracking;

use Database\Seeders\OrderTrackingLookupSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PurchaseOrderMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = '2026_12_20_000002_rework_purchase_orders';

    public function test_ac190_existing_purchase_orders_survive_the_migration(): void
    {
        $this->seed(OrderTrackingLookupSeeder::class);
        $this->rollBackToV119();

        $dealId = $this->insert('deals', [
            'deal_number' => 'Migrated deal',
            'bitrix_client_ref' => 'migrated-client',
            'status' => 'active',
            'imported_at' => now(),
        ], 'deal_id');
        $itemId = $this->insert('deal_items', [
            'deal_id' => $dealId,
            'product_name' => 'Old item',
            'quantity' => 4,
            'unit_price' => '20.00',
        ], 'deal_item_id');

        $pos = [];
        foreach ([
            'PO-A' => ['customer_order', 'generated', 'Old Supplier'],
            'PO-B' => ['customer_order', 'draft', " old\u{00A0} SUPPLIER "],
            'PO-C' => ['customer_order', 'draft', 'Another Supplier'],
            'PO-D' => ['reserved', 'superseded', null],
        ] as $number => [$sourceType, $status, $supplierName]) {
            $poId = $this->insert('purchase_orders', [
                'deal_id' => $dealId,
                'po_number' => $number,
                'source_type' => $sourceType,
                'supplier_name' => $supplierName,
                'status' => $status,
            ], 'po_id');
            $pos[$number] = [$poId, $this->insert('purchase_order_items', [
                'po_id' => $poId,
                'deal_item_id' => $itemId,
                'product_name' => 'Old item',
                'quantity' => 4,
                'unit_cost' => '12.25',
            ], 'po_item_id')];
        }
        foreach ([1, 2] as $quantity) {
            $rrId = $this->insert('receiving_reports', [
                'rr_number' => 'RR-'.$quantity,
                'po_id' => $pos['PO-A'][0],
                'status' => 'partial',
            ], 'rr_id');
            $this->insert('receiving_report_items', [
                'rr_id' => $rrId,
                'po_item_id' => $pos['PO-A'][1],
                'quantity_received' => $quantity,
            ], 'rr_item_id');
        }

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $this->assertDatabaseCount('purchase_orders', 4);
        $this->assertDatabaseCount('purchase_order_items', 4);
        $this->assertDatabaseCount('receiving_reports', 2);
        $this->assertDatabaseCount('receiving_report_items', 2);
        $this->assertFalse(Schema::hasColumn('purchase_orders', 'supplier_name'));

        $this->assertSame(
            [['SU00000001', 'Old Supplier'], ['SU00000002', 'Another Supplier']],
            DB::table('suppliers')->orderBy('supplier_code')->get()
                ->map(fn ($row): array => [$row->supplier_code, $row->name])->all(),
        );
        $migrated = DB::table('purchase_orders')->get()->keyBy('po_number');
        $this->assertNotNull($migrated['PO-A']->supplier_id);
        $this->assertEquals($migrated['PO-A']->supplier_id, $migrated['PO-B']->supplier_id);
        $this->assertNotEquals($migrated['PO-A']->supplier_id, $migrated['PO-C']->supplier_id);

        $this->assertSame('customer_order', $migrated['PO-D']->source_type);
        $this->assertSame('superseded', $migrated['PO-D']->status);
        $this->assertNull($migrated['PO-D']->supplier_id);
        $this->assertStringContainsString('reserved', $migrated['PO-D']->long_description);
        $this->assertNull($migrated['PO-A']->long_description);

        $this->assertDatabaseHas('purchase_order_items', [
            'po_item_id' => $pos['PO-A'][1],
            'description' => 'Old item',
            'quantity_ordered' => 4,
            'total' => '49.00',
            'quantity_received' => 3,
        ]);
        $this->assertDatabaseHas('purchase_order_items', [
            'po_item_id' => $pos['PO-B'][1],
            'quantity_received' => 0,
        ]);
    }

    private function rollBackToV119(): void
    {
        $migration = require database_path('migrations/'.self::MIGRATION.'.php');
        $migration->down();
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();

        $this->assertTrue(Schema::hasColumn('purchase_orders', 'supplier_name'));
    }

    private function insert(string $table, array $row, string $key): int
    {
        return (int) DB::table($table)->insertGetId([
            ...$row,
            'created_at' => now(),
            'updated_at' => now(),
        ], $key);
    }
}
