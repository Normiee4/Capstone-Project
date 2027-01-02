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

    private const ACCOUNTING = [
        'payment_mode_id', 'payment_term_id', 'vat_type_id', 'sale_category', 'is_government',
        'withholding_2307_rate_id', 'subtotal', 'vat_amount', 'withholding_amount', 'total',
    ];

    public function test_ac208_accounting_selections_survive_the_migration(): void
    {
        $this->rollBackMigration();

        $invoiced = $this->dealWithReview('Invoiced deal');
        $waiting = $this->dealWithReview('Waiting deal');
        $this->invoice($invoiced, 'SI-OLD');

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

    public function test_every_review_keeps_its_structured_figures_and_rolls_back_exactly(): void
    {
        $this->rollBackMigration();

        $waiting = $this->dealWithReview('Waiting deal', ['withholding_2307_rate_id' => DB::table('withholding_rates')->value('id')]);
        $noMode = $this->dealWithReview('No mode deal', ['payment_mode_id' => null, 'payment_term_id' => null]);
        $disputed = $this->dealWithReview('Disputed deal', ['total' => '100.00']);
        $this->invoice($disputed, 'SI-DISPUTED');
        $before = DB::table('deal_reviews')->orderBy('deal_review_id')->get(['deal_review_id', ...self::ACCOUNTING]);

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $archive = DB::table('deal_review_accounting_archive')->orderBy('deal_review_id')
            ->get(['deal_review_id', ...self::ACCOUNTING]);
        $this->assertEquals($this->normalize($before), $this->normalize($archive));
        $this->assertSame([$disputed], DB::table('deal_review_accounting_archive')
            ->where('differs_from_invoice', true)->pluck('deal_id')->map(fn ($id) => (int) $id)->all());
        // The issued invoice stays the source of truth.
        $this->assertDatabaseHas('sales_invoices', ['invoice_number' => 'SI-DISPUTED', 'total' => '106.00']);
        $this->assertStringContainsString('SI-DISPUTED', DB::table('deal_reviews')->where('deal_id', $disputed)->value('remarks'));
        $this->assertSame(
            'Chosen in Accounting before v3.0: no payment mode, no client term, VAT inclusive, products, government, amount due 106.00.',
            DB::table('deal_reviews')->where('deal_id', $noMode)->value('remarks'),
        );
        $this->assertNotNull(DB::table('deal_reviews')->where('deal_id', $waiting)->value('remarks'));

        $this->rollBackMigration();

        $this->assertFalse(Schema::hasTable('deal_review_accounting_archive'));
        $after = DB::table('deal_reviews')->orderBy('deal_review_id')->get(['deal_review_id', ...self::ACCOUNTING]);
        $this->assertEquals($this->normalize($before), $this->normalize($after));
    }

    private function rollBackMigration(): void
    {
        $this->seed(OrderTrackingLookupSeeder::class);
        $migration = require database_path('migrations/'.self::MIGRATION.'.php');
        $migration->down();
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();
        $this->assertTrue(Schema::hasColumn('deal_reviews', 'payment_mode_id'));
        $this->assertFalse(Schema::hasColumn('sales_invoices', 'payment_mode_id'));
    }

    /** @return list<array<string, mixed>> */
    private function normalize($rows): array
    {
        return $rows->map(fn ($row) => array_map(fn ($v) => $v === null ? null : (string) $v, (array) $row))->all();
    }

    private function invoice(int $dealId, string $number): void
    {
        DB::table('sales_invoices')->insert([
            'invoice_number' => $number,
            'deal_id' => $dealId,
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
    }

    /** @param array<string, mixed> $overrides */
    private function dealWithReview(string $number, array $overrides = []): int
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
            ...$overrides,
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
