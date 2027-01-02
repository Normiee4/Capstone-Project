<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->foreignId('payment_mode_id')->nullable()->constrained('payment_modes', 'id');
            $table->foreignId('payment_term_id')->nullable()->constrained('payment_terms', 'id');
            $table->enum('sale_category', ['products', 'services'])->nullable();
            $table->boolean('is_government')->default(false);
        });

        Schema::table('deal_reviews', function (Blueprint $table): void {
            $table->text('remarks')->nullable();
            $table->boolean('service_only')->default(false);
            $table->text('hold_reason')->nullable();
            $table->foreignId('held_by')->nullable()->constrained('users', 'id');
            $table->timestamp('held_at')->nullable();
        });

        // Every review's original accounting columns, kept verbatim so down() restores them exactly.
        Schema::create('deal_review_accounting_archive', function (Blueprint $table): void {
            $table->unsignedBigInteger('deal_review_id')->primary();
            $table->unsignedBigInteger('deal_id')->index();
            $table->unsignedBigInteger('payment_mode_id')->nullable();
            $table->unsignedBigInteger('payment_term_id')->nullable();
            $table->unsignedBigInteger('vat_type_id')->nullable();
            $table->string('sale_category')->nullable();
            $table->boolean('is_government')->nullable();
            $table->unsignedBigInteger('withholding_2307_rate_id')->nullable();
            $table->decimal('subtotal', 15, 2)->nullable();
            $table->decimal('vat_amount', 15, 2)->nullable();
            $table->decimal('withholding_amount', 15, 2)->nullable();
            $table->decimal('total', 15, 2)->nullable();
            $table->boolean('differs_from_invoice')->default(false);
            $table->timestamp('archived_at')->nullable();
        });

        $this->keepSelections();

        Schema::table('deal_reviews', function (Blueprint $table): void {
            $table->dropForeign(['payment_mode_id']);
            $table->dropForeign(['payment_term_id']);
            $table->dropForeign(['vat_type_id']);
            $table->dropForeign(['withholding_2307_rate_id']);
        });

        Schema::table('deal_reviews', function (Blueprint $table): void {
            $table->dropColumn([
                'payment_mode_id',
                'payment_term_id',
                'vat_type_id',
                'sale_category',
                'is_government',
                'withholding_2307_rate_id',
                'subtotal',
                'vat_amount',
                'withholding_amount',
                'total',
            ]);
        });
    }

    public function down(): void
    {
        // The old columns come back nullable: deals without an invoice have no values to restore.
        Schema::table('deal_reviews', function (Blueprint $table): void {
            $table->foreignId('payment_mode_id')->nullable()->constrained('payment_modes', 'id');
            $table->foreignId('payment_term_id')->nullable()->constrained('payment_terms', 'id');
            $table->foreignId('vat_type_id')->nullable()->constrained('vat_types', 'id');
            $table->enum('sale_category', ['products', 'services'])->nullable();
            $table->boolean('is_government')->default(false);
            $table->foreignId('withholding_2307_rate_id')->nullable()->constrained('withholding_rates', 'id');
            $table->decimal('subtotal', 15, 2)->nullable();
            $table->decimal('vat_amount', 15, 2)->nullable();
            $table->decimal('withholding_amount', 15, 2)->nullable();
            $table->decimal('total', 15, 2)->nullable();
        });

        // Reviews made after up() only have their invoice to restore from.
        foreach (DB::table('sales_invoices')->get() as $invoice) {
            DB::table('deal_reviews')->where('deal_id', $invoice->deal_id)->update([
                'payment_mode_id' => $invoice->payment_mode_id,
                'payment_term_id' => $invoice->payment_term_id,
                'vat_type_id' => $invoice->vat_type_id,
                'sale_category' => $invoice->sale_category,
                'is_government' => $invoice->is_government,
                'withholding_2307_rate_id' => $invoice->withholding_2307_rate_id,
                'subtotal' => $invoice->gross,
                'vat_amount' => $invoice->vat_amount,
                'withholding_amount' => $invoice->withholding_amount,
                'total' => $invoice->total,
            ]);
        }

        // Reviews that existed before up() get their exact original values back.
        foreach (DB::table('deal_review_accounting_archive')->get() as $original) {
            DB::table('deal_reviews')->where('deal_review_id', $original->deal_review_id)->update([
                'payment_mode_id' => $original->payment_mode_id,
                'payment_term_id' => $original->payment_term_id,
                'vat_type_id' => $original->vat_type_id,
                'sale_category' => $original->sale_category,
                'is_government' => (bool) $original->is_government,
                'withholding_2307_rate_id' => $original->withholding_2307_rate_id,
                'subtotal' => $original->subtotal,
                'vat_amount' => $original->vat_amount,
                'withholding_amount' => $original->withholding_amount,
                'total' => $original->total,
            ]);
        }

        Schema::dropIfExists('deal_review_accounting_archive');

        Schema::table('deal_reviews', function (Blueprint $table): void {
            $table->dropForeign(['held_by']);
        });
        Schema::table('deal_reviews', function (Blueprint $table): void {
            $table->dropColumn(['remarks', 'service_only', 'hold_reason', 'held_by', 'held_at']);
        });

        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->dropForeign(['payment_mode_id']);
            $table->dropForeign(['payment_term_id']);
        });
        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->dropColumn(['payment_mode_id', 'payment_term_id', 'sale_category', 'is_government']);
        });
    }

    // Archive every review, copy its selections to the invoice, and note the rest in remarks.
    // Source of truth: an existing invoice is the issued document, so its VAT type and amounts are
    // never changed; a review that disagrees with it is flagged and keeps its figures in the archive.
    private function keepSelections(): void
    {
        $modes = DB::table('payment_modes')->pluck('name', 'id');
        $terms = DB::table('payment_terms')->pluck('name', 'id');
        $vatTypes = DB::table('vat_types')->pluck('name', 'id');

        foreach (DB::table('deal_reviews')->get() as $review) {
            $invoice = DB::table('sales_invoices')->where('deal_id', $review->deal_id)->first();
            $differs = $invoice !== null && [
                $review->vat_type_id, $review->withholding_2307_rate_id, $review->subtotal,
                $review->vat_amount, $review->withholding_amount, $review->total,
            ] != [
                $invoice->vat_type_id, $invoice->withholding_2307_rate_id, $invoice->gross,
                $invoice->vat_amount, $invoice->withholding_amount, $invoice->total,
            ];

            DB::table('deal_review_accounting_archive')->insert([
                'deal_review_id' => $review->deal_review_id,
                'deal_id' => $review->deal_id,
                'payment_mode_id' => $review->payment_mode_id,
                'payment_term_id' => $review->payment_term_id,
                'vat_type_id' => $review->vat_type_id,
                'sale_category' => $review->sale_category,
                'is_government' => $review->is_government,
                'withholding_2307_rate_id' => $review->withholding_2307_rate_id,
                'subtotal' => $review->subtotal,
                'vat_amount' => $review->vat_amount,
                'withholding_amount' => $review->withholding_amount,
                'total' => $review->total,
                'differs_from_invoice' => $differs,
                'archived_at' => now(),
            ]);

            if ($invoice !== null) {
                // The invoice columns were added above, so this fills blanks and overwrites nothing.
                DB::table('sales_invoices')->where('invoice_id', $invoice->invoice_id)->update([
                    'payment_mode_id' => $review->payment_mode_id,
                    'payment_term_id' => $review->payment_term_id,
                    'sale_category' => $review->sale_category,
                    'is_government' => (bool) $review->is_government,
                ]);
            }

            $remarks = match (true) {
                $differs => sprintf(
                    'Accounting figures before v3.0 differed from invoice %s; the invoice was kept and the originals are in deal_review_accounting_archive.',
                    $invoice->invoice_number,
                ),
                $invoice === null && ($review->payment_mode_id !== null || $review->total !== null) => sprintf(
                    'Chosen in Accounting before v3.0: %s, %s, VAT %s, %s, %s, amount due %s.',
                    $modes[$review->payment_mode_id] ?? 'no payment mode',
                    $terms[$review->payment_term_id] ?? 'no client term',
                    $vatTypes[$review->vat_type_id] ?? 'not set',
                    $review->sale_category ?? 'no sale category',
                    $review->is_government ? 'government' : 'not government',
                    $review->total === null ? 'not set' : number_format((float) $review->total, 2, '.', ''),
                ),
                default => null,
            };

            if ($remarks !== null) {
                DB::table('deal_reviews')->where('deal_review_id', $review->deal_review_id)->update(['remarks' => $remarks]);
            }
        }
    }
};
