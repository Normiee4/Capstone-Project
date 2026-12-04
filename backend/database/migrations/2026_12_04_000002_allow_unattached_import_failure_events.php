<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stage_events', function (Blueprint $table) {
            $table->dropForeign(['deal_id']);
            $table->unsignedBigInteger('deal_id')->nullable()->change();
        });

        Schema::table('stage_events', function (Blueprint $table) {
            $table->foreign('deal_id')->references('deal_id')->on('deals');
        });
    }

    public function down(): void
    {
        if (DB::table('stage_events')->whereNull('deal_id')->exists()) {
            throw new RuntimeException('Cannot require a deal for stage events while import-failure events exist.');
        }

        Schema::table('stage_events', function (Blueprint $table) {
            $table->dropForeign(['deal_id']);
            $table->unsignedBigInteger('deal_id')->nullable(false)->change();
        });

        Schema::table('stage_events', function (Blueprint $table) {
            $table->foreign('deal_id')->references('deal_id')->on('deals');
        });
    }
};
