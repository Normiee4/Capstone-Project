<?php

namespace Tests\Feature\OrderTracking;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogLookupImportTest extends TestCase
{
    use RefreshDatabase;

    private function csv(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'lookups');
        file_put_contents($path, $contents);

        return $path;
    }

    public function test_it_adds_brands_and_updates_them_on_a_second_run(): void
    {
        $this->artisan('catalog:import-lookups', ['type' => 'brands', 'file' => $this->csv("code,name\nhp,HP\nDEL,Dell\n")])
            ->assertExitCode(0);
        $this->artisan('catalog:import-lookups', ['type' => 'brands', 'file' => $this->csv("code,name\nHP,Hewlett-Packard\n")])
            ->assertExitCode(0);

        $this->assertDatabaseCount('brands', 2);
        $this->assertDatabaseHas('brands', ['code' => 'HP', 'name' => 'Hewlett-Packard', 'is_active' => true]);
        $this->assertDatabaseHas('brands', ['code' => 'DEL', 'name' => 'Dell']);
    }

    public function test_a_bad_row_saves_nothing(): void
    {
        $this->artisan('catalog:import-lookups', ['type' => 'categories', 'file' => $this->csv("code,name\nLAP,Laptops\nTOOLONG,Desktops\nLAP,Again\n")])
            ->expectsOutputToContain('Line 3')
            ->expectsOutputToContain('Line 4: code LAP appears twice.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('categories', 0);
    }

    public function test_it_refuses_an_unknown_type_or_a_missing_header(): void
    {
        $this->artisan('catalog:import-lookups', ['type' => 'suppliers', 'file' => $this->csv("code,name\nA,B\n")])
            ->assertExitCode(1);
        $this->artisan('catalog:import-lookups', ['type' => 'brands', 'file' => $this->csv("HP,HP\n")])
            ->expectsOutputToContain('header code,name')
            ->assertExitCode(1);

        $this->assertDatabaseCount('brands', 0);
    }
}
