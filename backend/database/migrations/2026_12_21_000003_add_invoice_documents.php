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
            $table->enum('document_type', ['si', 'wr'])->default('si')->after('invoice_number');
        });

        Schema::create('delivery_receipts', function (Blueprint $table): void {
            $table->id('dr_id');
            $table->string('dr_number', 20)->unique();
            $table->foreignId('deal_id')->unique()->constrained('deals', 'deal_id');
            $table->foreignId('invoice_id')->unique()->constrained('sales_invoices', 'invoice_id');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('sales_invoices')->where('document_type', 'wr')->exists()) {
            throw new RuntimeException(
                'Cannot remove warranty receipts while sales invoices use them.',
            );
        }

        Schema::dropIfExists('delivery_receipts');

        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->dropColumn('document_type');
        });
    }
};
