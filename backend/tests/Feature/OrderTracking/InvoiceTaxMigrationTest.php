<?php

namespace Tests\Feature\OrderTracking;

use Database\Seeders\OrderTrackingLookupSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InvoiceTaxMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = '2026_12_20_000003_move_taxes_to_sales_invoices';

    public function test_ac208_accounting_selections_survive_the_migration(): void
    {
        $this->seed(OrderTrackingLookupSeeder::class);
        $migration = require database_path('migrations/'.self::MIGRATION.'.php');
        $migration->down();
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();
        $this->assertTrue(Schema::hasColumn('deal_reviews', 'payment_mode_id'));
        $this->assertFalse(Schema::hasColumn('sales_invoices', 'payment_mode_id'));

        $invoiced = $this->dealWithReview('Invoiced deal');
        $waiting = $this->dealWithReview('Waiting deal');
        DB::table('sales_invoices')->insert([
            'invoice_number' => 'SI-OLD',
            'deal_id' => $invoiced,
            'si_date' => '2026-12-14',
            'vat_type_id' => $this->lookupId('vat_types', 'inclusive'),
            'gross' => '112.00',
            'vat_amount' => '12.00',
            'net' => '100.00',
            'withholding_amount' => '6.00',
            'total' => '106.00',
            'gross_profit' => '50.00',
            'status' => 'issued',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $this->assertFalse(Schema::hasColumn('deal_reviews', 'payment_mode_id'));
        $this->assertDatabaseCount('deal_reviews', 2);
        $this->assertDatabaseHas('sales_invoices', [
            'invoice_number' => 'SI-OLD',
            'payment_mode_id' => $this->lookupId('payment_modes', 'check'),
            'payment_term_id' => $this->termId(),
            'sale_category' => 'products',
            'is_government' => true,
            'total' => '106.00',
        ]);
        $this->assertNull(DB::table('deal_reviews')->where('deal_id', $invoiced)->value('remarks'));
        $this->assertSame(
            'Chosen in Accounting before v3.0: check, 30 DAYS TERMS, VAT inclusive, products, government, amount due 106.00.',
            DB::table('deal_reviews')->where('deal_id', $waiting)->value('remarks'),
        );
    }

    private function dealWithReview(string $number): int
    {
        $dealId = (int) DB::table('deals')->insertGetId([
            'deal_number' => $number,
            'bitrix_client_ref' => 'migrated-client',
            'status' => 'active',
            'imported_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], 'deal_id');
        DB::table('deal_reviews')->insert([
            'deal_id' => $dealId,
            'payment_mode_id' => $this->lookupId('payment_modes', 'check'),
            'payment_term_id' => $this->termId(),
            'vat_type_id' => $this->lookupId('vat_types', 'inclusive'),
            'sale_category' => 'products',
            'is_government' => true,
            'subtotal' => '112.00',
            'vat_amount' => '12.00',
            'withholding_amount' => '6.00',
            'total' => '106.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $dealId;
    }

    private function lookupId(string $table, string $name): int
    {
        return (int) DB::table($table)->where('name', $name)->value('id');
    }

    private function termId(): int
    {
        return (int) DB::table('payment_terms')
            ->where('name', '30 DAYS TERMS')
            ->where('type', 'client')
            ->value('id');
    }
}
