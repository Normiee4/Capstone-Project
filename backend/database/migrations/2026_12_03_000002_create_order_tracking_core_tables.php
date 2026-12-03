<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deals', function (Blueprint $table) {
            $table->id('deal_id');
            $table->string('deal_number', 100)->unique();
            $table->string('bitrix_deal_id', 50)->nullable()->unique();
            $table->string('bitrix_client_ref', 100);
            $table->foreignId('sales_owner_user_id')->nullable()->constrained('users', 'id')->nullOnDelete();
            $table->enum('status', ['active', 'completed', 'cancelled'])->default('active');
            $table->timestamp('imported_at');
            $table->timestamps();
        });

        Schema::create('deal_items', function (Blueprint $table) {
            $table->id('deal_item_id');
            $table->foreignId('deal_id')->constrained('deals', 'deal_id')->cascadeOnDelete();
            $table->string('product_name', 255);
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 15, 2);
            $table->timestamps();
        });

        Schema::create('deal_stages', function (Blueprint $table) {
            $table->id('deal_stage_id');
            $table->foreignId('deal_id')->constrained('deals', 'deal_id')->cascadeOnDelete();
            $table->enum('stage', ['lead_crm', 'accounting', 'purchasing', 'inventory', 'invoice', 'delivery', 'collection']);
            $table->enum('status', ['not_started', 'in_progress', 'partial', 'done', 'returned'])->default('not_started');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['deal_id', 'stage']);
        });

        Schema::create('stage_events', function (Blueprint $table) {
            $table->id('event_id');
            $table->foreignId('deal_id')->constrained('deals', 'deal_id');
            $table->string('stage', 30);
            $table->string('event_type', 60);
            $table->foreignId('actor_user_id')->nullable()->constrained('users', 'id')->nullOnDelete();
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('import_failures', function (Blueprint $table) {
            $table->id('import_failure_id');
            $table->string('bitrix_deal_id', 50);
            $table->string('deal_number', 100)->nullable();
            $table->string('failed_check', 60);
            $table->text('reason');
            $table->enum('status', ['needs_fixing', 'resolved'])->default('needs_fixing');
            $table->unsignedInteger('attempts')->default(1);
            $table->timestamp('last_attempt_at');
            $table->timestamps();
        });

        Schema::create('stage_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users', 'id')->cascadeOnDelete();
            $table->enum('stage', ['lead_crm', 'accounting', 'purchasing', 'inventory', 'invoice', 'delivery', 'collection']);
            $table->timestamps();
            $table->unique(['user_id', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_assignments');
        Schema::dropIfExists('import_failures');
        Schema::dropIfExists('stage_events');
        Schema::dropIfExists('deal_stages');
        Schema::dropIfExists('deal_items');
        Schema::dropIfExists('deals');
    }
};
