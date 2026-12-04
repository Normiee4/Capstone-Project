<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $stages = [
        'lead_crm',
        'accounting',
        'purchasing',
        'inventory',
        'technical',
        'invoice',
        'delivery',
        'collection',
    ];

    public function up(): void
    {
        $this->updateStageColumns($this->stages);
    }

    public function down(): void
    {
        if (DB::table('deal_stages')->where('stage', 'technical')->exists()
            || DB::table('stage_assignments')->where('stage', 'technical')->exists()) {
            throw new RuntimeException('Cannot remove technical tracking stage while technical rows exist.');
        }

        $stages = array_values(array_diff($this->stages, ['technical']));
        $this->updateStageColumns($stages);
    }

    private function updateStageColumns(array $stages): void
    {
        foreach (['deal_stages', 'stage_assignments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($stages) {
                $table->enum('stage', $stages)->change();
            });
        }
    }
};
