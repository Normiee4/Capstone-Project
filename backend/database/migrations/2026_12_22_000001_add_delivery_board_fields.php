<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deliveries', function (Blueprint $table): void {
            $table->unsignedSmallInteger('box_count')->default(1);
            $table->string('vehicle_type', 50)->nullable();
            $table->string('remarks', 500)->nullable();
            $table->string('proof_photo_path', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('deliveries', function (Blueprint $table): void {
            $table->dropColumn(['box_count', 'vehicle_type', 'remarks', 'proof_photo_path']);
        });
    }
};
