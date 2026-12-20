<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OrderTrackingLookupSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['cash', 'check', 'bank transfer'],
            ['inclusive', 'zero-rated', 'exempt'],
            ['none'],
        ] as $index => $names) {
            $table = ['payment_modes', 'vat_types', 'withholding_rates'][$index];
            foreach ($names as $name) {
                DB::table($table)->insertOrIgnore([
                    'name' => $name,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $terms = [
            ['COD', 'supplier', null],
            ['7 DAYS PDC', 'supplier', 7],
            ['15 DAYS PDC', 'supplier', 15],
            ['30 DAYS PDC', 'supplier', 30],
            ['30 DAYS TERMS', 'supplier', 30],
            ['50% CASH', 'supplier', null],
            ['50% - 30DAYS', 'supplier', 30],
            ['PREPAID', 'supplier', null],
            ['CASH/COD', 'client', null],
            ['7 DAYS TERMS', 'client', 7],
            ['15 DAYS TERMS', 'client', 15],
            ['30 DAYS TERMS', 'client', 30],
            ['45 DAYS TERMS', 'client', 45],
            ['60 DAYS TERMS', 'client', 60],
        ];
        foreach ($terms as [$name, $type, $days]) {
            DB::table('payment_terms')->insertOrIgnore([
                'name' => $name,
                'type' => $type,
                'days' => $days,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
