<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['payment_modes', 'vat_types', 'withholding_rates'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table) {
                $table->id();
                $table->string('name', 100)->unique();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        Schema::create('payment_terms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->enum('type', ['supplier', 'client']);
            $table->unsignedInteger('days')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['name', 'type']);
        });

        DB::table('payment_modes')->insert([
            ['name' => 'cash', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'check', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'bank transfer', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('vat_types')->insert([
            ['name' => 'inclusive', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'zero-rated', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'exempt', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('withholding_rates')->insert([
            ['name' => 'none', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $supplierTerms = [
            ['COD', null], ['7 DAYS PDC', 7], ['15 DAYS PDC', 15],
            ['30 DAYS PDC', 30], ['30 DAYS TERMS', 30], ['50% CASH', null],
            ['50% - 30DAYS', 30],
        ];
        $clientTerms = [
            ['CASH/COD', null], ['7 DAYS TERMS', 7], ['15 DAYS TERMS', 15],
            ['30 DAYS TERMS', 30], ['45 DAYS TERMS', 45], ['60 DAYS TERMS', 60],
        ];
        $rows = [];
        foreach (array_merge(
            array_map(fn ($term) => ['supplier', $term[0], $term[1]], $supplierTerms),
            array_map(fn ($term) => ['client', $term[0], $term[1]], $clientTerms)
        ) as [$type, $name, $days]) {
            $rows[] = [
                'name' => $name,
                'type' => $type,
                'days' => $days,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('payment_terms')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_terms');
        Schema::dropIfExists('withholding_rates');
        Schema::dropIfExists('vat_types');
        Schema::dropIfExists('payment_modes');
    }
};
