<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_fields', function (Blueprint $table) {
            $table->id('field_id');
            $table->foreignId('module_id')
                ->constrained('modules', 'module_id')
                ->cascadeOnDelete();
            $table->string('field_name', 100);
            $table->enum('field_type', ['int', 'amount', 'text', 'date', 'status']);
            $table->boolean('is_required')->default(false);
            $table->json('enum_options')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['module_id', 'field_name'], 'module_fields_module_name_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_fields');
    }
};
