<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_pipeline_rules', function (Blueprint $table) {
            $table->id('rule_id');
            $table->foreignId('module_id')
                ->constrained('modules', 'module_id')
                ->cascadeOnDelete();
            $table->string('field_name', 100);
            $table->enum('rule_type', ['required', 'min', 'max', 'regex', 'in']);
            $table->string('rule_value')->nullable();
            $table->string('error_message')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_pipeline_rules');
    }
};
