<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id('brand_id');
            // Not unique: some brands have two codes.
            $table->string('name', 100);
            $table->string('code', 3)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id('category_id');
            $table->string('name', 100);
            $table->string('code', 3)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id('product_id');
            $table->string('item_code', 20)->unique();
            $table->foreignId('brand_id')->constrained('brands', 'brand_id')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('categories', 'category_id')->restrictOnDelete();
            $table->string('description', 255);
            $table->string('cost_type', 50)->nullable();
            $table->boolean('is_serialized')->default(false);
            $table->boolean('is_bundle')->default(false);
            $table->unsignedInteger('reorder_limit')->default(0);
            $table->decimal('default_selling_price', 15, 2)->nullable();
            $table->unsignedInteger('quantity_on_hand')->default(0);
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id('supplier_id');
            $table->string('supplier_code', 10)->unique();
            $table->string('name', 255);
            $table->string('address_1', 255)->nullable();
            $table->string('address_2', 255)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('mobile', 50)->nullable();
            $table->string('contact_person_1', 255)->nullable();
            $table->string('contact_person_2', 255)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('tin', 50)->nullable();
            $table->foreignId('default_payment_term_id')->nullable()->constrained('payment_terms', 'id');
            $table->boolean('default_ewt')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('brands');
    }
};
