<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->enum('stage', [
                'lead_crm', 'accounting', 'purchasing', 'inventory', 'technical', 'invoice', 'delivery', 'collection',
            ])->nullable()->unique()->after('department_status');
        });
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropUnique(['stage']);
            $table->dropColumn('stage');
        });
    }
};
