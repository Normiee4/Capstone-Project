<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->enum('status', [
                'draft',
                'generated',
                'superseded',
                'partially_received',
                'received',
                'cancelled',
            ])->default('draft')->change();
        });
    }

    public function down(): void
    {
        if (DB::table('purchase_orders')
            ->whereIn('status', ['partially_received', 'received', 'cancelled'])
            ->exists()) {
            throw new RuntimeException(
                'Cannot remove Inventory PO statuses while partially_received, received, or cancelled PO rows exist.',
            );
        }

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->enum('status', [
                'draft',
                'generated',
                'superseded',
            ])->default('draft')->change();
        });
    }
};
