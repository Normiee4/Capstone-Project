<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_records', function (Blueprint $table) {
            $table->id('record_id');
            $table->foreignId('module_id')
                ->constrained('modules', 'module_id')
                ->cascadeOnDelete();
            $table->foreignId('department_id')
                ->constrained('departments', 'department_id')
                ->cascadeOnDelete();
            $table->foreignId('assigned_to')
                ->nullable()
                ->constrained('users', 'id')
                ->nullOnDelete();
            $table->string('aggregate_key', 150)->nullable()->index();
            $table->enum('status', ['open', 'in_progress', 'completed', 'approved', 'archived'])->default('open');
            $table->json('payload');
            $table->enum('source', ['manual', 'import', 'api', 'webhook'])->default('manual');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_records');
    }
};
