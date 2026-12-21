<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stage_comments', function (Blueprint $table): void {
            $table->id('comment_id');
            $table->foreignId('deal_id')->constrained('deals', 'deal_id')->cascadeOnDelete();
            $table->enum('stage', ['lead_crm', 'accounting', 'purchasing', 'inventory', 'technical', 'invoice', 'delivery', 'collection']);
            $table->foreignId('user_id')->constrained('users');
            $table->text('body');
            $table->json('mentioned_user_ids');
            // Comments are never edited, so there is no updated_at.
            $table->timestamp('created_at')->nullable();
            $table->index(['deal_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_comments');
    }
};
