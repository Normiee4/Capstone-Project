<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deal_reviews', function (Blueprint $table) {
            // Spec leaves all FK deletion behavior unspecified, so no onDelete clause is added.
            $table->id('deal_review_id');
            $table->foreignId('deal_id')->unique()->constrained('deals', 'deal_id');
            $table->foreignId('payment_mode_id')->constrained('payment_modes', 'id');
            $table->foreignId('payment_term_id')->nullable()->constrained('payment_terms', 'id');
            $table->foreignId('vat_type_id')->constrained('vat_types', 'id');
            $table->enum('sale_category', ['products', 'services']);
            $table->boolean('is_government')->default(false);
            $table->foreignId('withholding_2307_rate_id')->nullable()->constrained('withholding_rates', 'id');
            $table->decimal('subtotal', 15, 2);
            $table->decimal('vat_amount', 15, 2);
            $table->decimal('withholding_amount', 15, 2);
            $table->decimal('total', 15, 2);
            $table->foreignId('validated_by')->nullable()->constrained('users', 'id');
            $table->foreignId('approved_by')->nullable()->constrained('users', 'id');
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->text('return_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deal_reviews');
    }
};
