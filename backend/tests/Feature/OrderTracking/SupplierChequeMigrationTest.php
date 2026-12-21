<?php

namespace Tests\Feature\OrderTracking;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SupplierChequeMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = '2026_12_24_000002_create_supplier_cheques_table';

    public function test_ac297_cheques_migration_runs_and_rolls_back_without_losing_pos(): void
    {
        $migration = require database_path('migrations/'.self::MIGRATION.'.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('supplier_cheques'));

        $poId = DB::table('purchase_orders')->insertGetId([
            'po_number' => 'PO-OLD-CHEQUE',
            'source_type' => 'restock',
            'status' => 'generated',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'po_id');

        $migration->up();
        $migration->down();
        $migration->up();

        $this->assertTrue(Schema::hasTable('supplier_cheques'));
        $this->assertSame('PO-OLD-CHEQUE', DB::table('purchase_orders')->where('po_id', $poId)->value('po_number'));

        // The older PO rework migration refuses to roll back while restock POs exist.
        DB::table('purchase_orders')->where('po_id', $poId)->delete();
    }
}
