<?php

namespace Tests\Feature\OrderTracking;

use Database\Seeders\OrderTrackingLookupSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class StageMoveMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const READY_MIGRATION = '2026_12_21_000002_add_ready_to_deal_stage_status';

    private const DOCUMENTS_MIGRATION = '2026_12_21_000003_add_invoice_documents';

    public function test_ac246_ready_status_keeps_rows_and_blocks_rollback_while_used(): void
    {
        $dealId = $this->deal('Migrated stage deal');
        DB::table('deal_stages')->insert([
            ['deal_id' => $dealId, 'stage' => 'accounting', 'status' => 'done', 'created_at' => now(), 'updated_at' => now()],
            ['deal_id' => $dealId, 'stage' => 'purchasing', 'status' => 'partial', 'created_at' => now(), 'updated_at' => now()],
            ['deal_id' => $dealId, 'stage' => 'technical', 'status' => 'not_required', 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('deal_stages')->where('stage', 'purchasing')->update(['status' => 'ready']);
        $migration = require database_path('migrations/'.self::READY_MIGRATION.'.php');

        try {
            $migration->down();
            $this->fail('Rollback must be refused while a ready row exists.');
        } catch (RuntimeException) {
            // expected
        }
        $this->assertSame('ready', DB::table('deal_stages')->where('stage', 'purchasing')->value('status'));

        DB::table('deal_stages')->where('stage', 'purchasing')->update(['status' => 'partial']);
        $migration->down();
        $migration->up();

        $this->assertSame(
            ['accounting' => 'done', 'purchasing' => 'partial', 'technical' => 'not_required'],
            DB::table('deal_stages')->orderBy('deal_stage_id')->pluck('status', 'stage')->all(),
        );
        DB::table('deal_stages')->where('stage', 'purchasing')->update(['status' => 'ready']);
        $this->assertSame('ready', DB::table('deal_stages')->where('stage', 'purchasing')->value('status'));

        // The suite rolls every migration back after the test, which the rollback guards would refuse.
        DB::table('deal_stages')->delete();
    }

    public function test_ac257_existing_invoices_become_sales_invoices(): void
    {
        $this->seed(OrderTrackingLookupSeeder::class);
        $migration = require database_path('migrations/'.self::DOCUMENTS_MIGRATION.'.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('sales_invoices', 'document_type'));
        $this->assertFalse(Schema::hasTable('delivery_receipts'));

        $invoiceId = $this->invoice($this->deal('Old invoice deal'), 'SI-OLD-257');
        $migration->up();

        $this->assertTrue(Schema::hasTable('delivery_receipts'));
        $this->assertSame('si', DB::table('sales_invoices')->where('invoice_id', $invoiceId)->value('document_type'));
        $this->assertSame('SI-OLD-257', DB::table('sales_invoices')->where('invoice_id', $invoiceId)->value('invoice_number'));

        DB::table('sales_invoices')->where('invoice_id', $invoiceId)->update(['document_type' => 'wr']);
        try {
            $migration->down();
            $this->fail('Rollback must be refused while a warranty receipt exists.');
        } catch (RuntimeException) {
            // expected
        }
        $this->assertTrue(Schema::hasColumn('sales_invoices', 'document_type'));

        DB::table('sales_invoices')->where('invoice_id', $invoiceId)->update(['document_type' => 'si']);
    }

    private function deal(string $number): int
    {
        return (int) DB::table('deals')->insertGetId([
            'deal_number' => $number,
            'bitrix_client_ref' => 'migration-client',
            'status' => 'active',
            'imported_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], 'deal_id');
    }

    private function invoice(int $dealId, string $number): int
    {
        return (int) DB::table('sales_invoices')->insertGetId([
            'invoice_number' => $number,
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
    }
}
