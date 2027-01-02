<?php

namespace Tests\Feature\OrderTracking;

use Database\Seeders\DatabaseSeeder;
use Database\Seeders\OrderTrackingLookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrderTrackingLookupSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_creates_order_tracking_lookup_values(): void
    {
        DB::table('payment_modes')->delete();
        DB::table('vat_types')->delete();
        DB::table('withholding_rates')->delete();
        DB::table('payment_terms')->delete();

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('payment_modes', ['name' => 'cash']);
        $this->assertDatabaseHas('vat_types', ['name' => 'inclusive']);
        $this->assertDatabaseHas('withholding_rates', ['name' => 'none']);
        $this->assertDatabaseHas('payment_terms', [
            'name' => 'COD',
            'type' => 'supplier',
        ]);
    }

    public function test_order_tracking_lookup_seeder_does_not_create_duplicates_when_run_twice(): void
    {
        $this->seed(OrderTrackingLookupSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);

        // The seeder adds 3 modes; migrations add COD, Credit line and Card.
        $this->assertDatabaseCount('payment_modes', 6);
        $this->assertDatabaseHas('payment_modes', ['name' => 'Card', 'is_active' => true]);
        $this->assertDatabaseCount('vat_types', 3);
        $this->assertDatabaseCount('withholding_rates', 1);
        $this->assertDatabaseCount('payment_terms', 14);
        $this->assertDatabaseHas('payment_terms', ['name' => 'PREPAID', 'type' => 'supplier', 'days' => null]);
    }

    public function test_order_tracking_lookup_seeder_preserves_admin_edits_to_existing_values(): void
    {
        $this->seed(OrderTrackingLookupSeeder::class);

        DB::table('payment_modes')
            ->where('name', 'cash')
            ->update(['is_active' => false]);
        DB::table('payment_terms')
            ->where('name', 'COD')
            ->where('type', 'supplier')
            ->update(['days' => 99]);

        $this->seed(OrderTrackingLookupSeeder::class);

        $this->assertDatabaseHas('payment_modes', [
            'name' => 'cash',
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('payment_terms', [
            'name' => 'COD',
            'type' => 'supplier',
            'days' => 99,
        ]);
    }
}
