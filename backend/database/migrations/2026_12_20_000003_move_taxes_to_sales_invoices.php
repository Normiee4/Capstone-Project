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

    // Copy what Accounting chose to the invoice, or keep it as text when there is no invoice yet.
    private function keepSelections(): void
    {
        $modes = DB::table('payment_modes')->pluck('name', 'id');
        $terms = DB::table('payment_terms')->pluck('name', 'id');
        $vatTypes = DB::table('vat_types')->pluck('name', 'id');

        foreach (DB::table('deal_reviews')->get() as $review) {
            // Only a rolled-back database can have a review without a payment mode.
            if ($review->payment_mode_id === null) {
                continue;
            }

            $invoice = DB::table('sales_invoices')->where('deal_id', $review->deal_id);

            if ($invoice->exists()) {
                $invoice->update([
                    'payment_mode_id' => $review->payment_mode_id,
                    'payment_term_id' => $review->payment_term_id,
                    'sale_category' => $review->sale_category,
                    'is_government' => $review->is_government,
                ]);

                continue;
            }

            DB::table('deal_reviews')->where('deal_review_id', $review->deal_review_id)->update([
                'remarks' => sprintf(
                    'Chosen in Accounting before v3.0: %s, %s, VAT %s, %s, %s, amount due %s.',
                    $modes[$review->payment_mode_id],
                    $terms[$review->payment_term_id] ?? 'no client term',
                    $vatTypes[$review->vat_type_id],
                    $review->sale_category,
                    $review->is_government ? 'government' : 'not government',
                    number_format((float) $review->total, 2, '.', ''),
                ),
            ]);
        }
    }
};
