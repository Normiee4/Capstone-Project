<?php

namespace Tests\Feature\OrderTracking;

use Database\Seeders\OrderTrackingLookupSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CollectionMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = '2026_12_23_000001_create_payments_table';

    public function test_ac283_payments_migration_keeps_invoices_and_adds_modes_once(): void
    {
        $this->seed(OrderTrackingLookupSeeder::class);
        $migration = require database_path('migrations/'.self::MIGRATION.'.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('payments'));
        $this->assertFalse(Schema::hasColumn('sales_invoices', 'cert_2307_received_on'));

        $dealId = DB::table('deals')->insertGetId([
            'deal_number' => 'Old collection deal',
            'bitrix_client_ref' => 'migration-client',
            'status' => 'active',
            'imported_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], 'deal_id');
        $invoiceId = DB::table('sales_invoices')->insertGetId([
            'invoice_number' => 'SI-OLD-283',
            'deal_id' => $dealId,
            'si_date' => '2026-12-14',
            'vat_type_id' => DB::table('vat_types')->where('name', 'inclusive')->value('id'),
            'gross' => '112.00',
            'vat_amount' => '12.00',
            'net' => '100.00',
            'withholding_amount' => '1.00',
            'total' => '111.00',
            'gross_profit' => '50.00',
            'status' => 'issued',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'invoice_id');

        $migration->up();
        $migration->down();
        $migration->up();

        $this->assertTrue(Schema::hasTable('payments'));
        $invoice = DB::table('sales_invoices')->where('invoice_id', $invoiceId)->first();
        $this->assertSame('SI-OLD-283', $invoice->invoice_number);
        $this->assertNull($invoice->cert_2307_received_on);
        foreach (['check', 'credit line'] as $name) {
            $this->assertSame(1, DB::table('payment_modes')->whereRaw('LOWER(name) = ?', [$name])->count(), $name);
        }
    }
}
