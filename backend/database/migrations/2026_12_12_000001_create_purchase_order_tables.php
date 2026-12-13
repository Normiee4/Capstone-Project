<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id('po_id');
            $table->foreignId('deal_id')->constrained('deals', 'deal_id')->cascadeOnDelete();
            $table->string('po_number', 100)->unique();
            $table->enum('source_type', ['customer_order', 'restock', 'reserved']);
            $table->string('supplier_name', 255)->nullable();
            $table->foreignId('payment_term_id')->nullable()->constrained('payment_terms', 'id');
            $table->enum('status', ['draft', 'generated', 'superseded'])->default('draft');
            $table->foreignId('replaces_po_id')->nullable();
            $table->timestamps();

            $table->foreign('replaces_po_id')
                ->references('po_id')
                ->on('purchase_orders')
                ->nullOnDelete();
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id('po_item_id');
            $table->foreignId('po_id')->constrained('purchase_orders', 'po_id')->cascadeOnDelete();
            $table->foreignId('deal_item_id')->constrained('deal_items', 'deal_item_id')->cascadeOnDelete();
            $table->string('product_name', 255);
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 15, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
    }
};
