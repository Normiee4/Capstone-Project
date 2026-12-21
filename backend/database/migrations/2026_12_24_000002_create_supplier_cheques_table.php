<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_cheques', function (Blueprint $table): void {
            $table->id('cheque_id');
            $table->foreignId('po_id')->constrained('purchase_orders', 'po_id');
            $table->string('cheque_number', 50);
            $table->date('cheque_date');
            $table->string('bank', 100)->nullable();
            $table->string('payee', 255);
            $table->decimal('amount', 15, 2);
            $table->foreignId('created_by')->constrained('users');
            // Cheques are never edited, so there is no updated_at.
            $table->timestamp('created_at')->nullable();
            $table->index(['po_id', 'cheque_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_cheques');
    }
};
