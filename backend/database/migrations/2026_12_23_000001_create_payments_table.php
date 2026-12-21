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
            $table->date('cert_2307_received_on')->nullable();
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->id('payment_id');
            $table->foreignId('invoice_id')->constrained('sales_invoices', 'invoice_id');
            $table->foreignId('deal_id')->constrained('deals', 'deal_id');
            $table->foreignId('payment_mode_id')->constrained('payment_modes');
            $table->decimal('amount', 15, 2);
            $table->date('paid_at');
            $table->string('collection_receipt_number', 100)->nullable();
            $table->string('reference_no', 100)->nullable();
            $table->string('bank', 100)->nullable();
            $table->string('card_term', 50)->nullable();
            $table->string('approval_code', 100)->nullable();
            $table->date('cheque_date')->nullable();
            $table->string('remarks', 500)->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
        });

        // The seeder already adds a lowercase "check"; SQLite compares names case-sensitively.
        foreach (['Check', 'Credit line'] as $name) {
            if (! DB::table('payment_modes')->whereRaw('LOWER(name) = ?', [strtolower($name)])->exists()) {
                DB::table('payment_modes')->insert([
                    'name' => $name, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');

        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->dropColumn('cert_2307_received_on');
        });
    }
};
