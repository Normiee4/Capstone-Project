<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('payment_modes')->whereRaw('LOWER(name) = ?', ['card'])->exists()) {
            DB::table('payment_modes')->insert([
                'name' => 'Card', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $id = DB::table('payment_modes')->where('name', 'Card')->value('id');

        // Keep it if payments already use it.
        if ($id !== null && ! DB::table('payments')->where('payment_mode_id', $id)->exists()) {
            DB::table('payment_modes')->where('id', $id)->delete();
        }
    }
};
