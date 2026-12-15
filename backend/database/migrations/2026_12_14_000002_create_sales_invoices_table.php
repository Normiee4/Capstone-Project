<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_invoices', function (Blueprint $table) {
            $table->id('invoice_id');
            $table->string('invoice_number', 100)->unique();
            $table->foreignId('deal_id')->unique()->constrained('deals', 'deal_id')->cascadeOnDelete();
            $table->date('si_date');
            $table->foreignId('vat_type_id')->constrained('vat_types', 'id');
            $table->foreignId('withholding_2307_rate_id')->nullable()->constrained('withholding_rates', 'id');
            $table->decimal('gross', 15, 2);
            $table->decimal('vat_amount', 15, 2);
            $table->decimal('net', 15, 2);
            $table->decimal('withholding_amount', 15, 2);
            $table->decimal('total', 15, 2);
            $table->decimal('gross_profit', 15, 2);
            $table->enum('status', ['draft', 'issued'])->default('draft');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_invoices');
    }
};
