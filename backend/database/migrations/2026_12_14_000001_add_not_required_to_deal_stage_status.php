<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deal_stages', function (Blueprint $table): void {
            $table->enum('status', [
                'not_started',
                'in_progress',
                'partial',
                'done',
                'returned',
                'not_required',
            ])->default('not_started')->change();
        });
    }

    public function down(): void
    {
        if (DB::table('deal_stages')->where('status', 'not_required')->exists()) {
            throw new RuntimeException(
                'Cannot remove not_required deal stage status while rows use it.',
            );
        }

        Schema::table('deal_stages', function (Blueprint $table): void {
            $table->enum('status', [
                'not_started',
                'in_progress',
                'partial',
                'done',
                'returned',
            ])->default('not_started')->change();
        });
    }
};
