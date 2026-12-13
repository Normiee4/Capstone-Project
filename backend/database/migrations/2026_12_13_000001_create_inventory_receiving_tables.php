<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receiving_reports', function (Blueprint $table) {
            $table->id('rr_id');
            $table->string('rr_number', 100)->unique();
            $table->foreignId('po_id')->constrained('purchase_orders', 'po_id')->restrictOnDelete();
            $table->string('dr_number', 100)->nullable();
            $table->enum('status', ['partial', 'complete']);
            $table->timestamps();
        });

        Schema::create('receiving_report_items', function (Blueprint $table) {
            $table->id('rr_item_id');
            $table->foreignId('rr_id')->constrained('receiving_reports', 'rr_id')->cascadeOnDelete();
            $table->foreignId('po_item_id')->constrained('purchase_order_items', 'po_item_id')->restrictOnDelete();
            $table->unsignedInteger('quantity_received');
            $table->timestamps();
        });

        Schema::create('item_serials', function (Blueprint $table) {
            $table->id('serial_id');
            $table->string('serial_number', 255)->unique();
            $table->foreignId('rr_item_id')->constrained('receiving_report_items', 'rr_item_id')->cascadeOnDelete();
            $table->foreignId('deal_id')->constrained('deals', 'deal_id')->cascadeOnDelete();
            $table->foreignId('po_id')->constrained('purchase_orders', 'po_id')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_serials');
        Schema::dropIfExists('receiving_report_items');
        Schema::dropIfExists('receiving_reports');
    }
};
