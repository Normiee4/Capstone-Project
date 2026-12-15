<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deliveries', function (Blueprint $table) {
            $table->id('delivery_id');
            $table->foreignId('deal_id')->unique()->constrained('deals', 'deal_id')->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('sales_invoices', 'invoice_id');
            $table->date('schedule_date');
            $table->enum('slot', ['AM', 'PM']);
            $table->text('address');
            $table->json('personnel');
            $table->decimal('cod_collected_amount', 15, 2)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->enum('status', ['scheduled', 'delivered', 'partial'])->default('scheduled');
            $table->timestamps();
        });

        $now = now();
        DB::table('payment_modes')->insertOrIgnore([
            'name' => 'COD',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('deliveries');
    }
};
