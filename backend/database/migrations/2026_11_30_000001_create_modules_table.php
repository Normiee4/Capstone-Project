<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modules', function (Blueprint $table) {
            $table->id('module_id');
            $table->foreignId('department_id')
                ->constrained('departments', 'department_id')
                ->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('address_key', 100)->unique();
            $table->string('aggregate_record', 150);
            $table->text('description')->nullable();
            $table->enum('type', ['native', 'external'])->default('native');
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->enum('connection_status', ['connected', 'disconnected', 'pending', 'n/a'])->default('n/a');
            $table->json('connection_config')->nullable();
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users', 'id')
                ->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('modules');
    }
};
