<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\Module;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Module>
 */
class ModuleFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'department_id' => Department::factory(),
            'name' => ucwords($name),
            'address_key' => Str::slug($name).'-'.fake()->unique()->numberBetween(100, 999),
            'aggregate_record' => 'Record ID',
            'description' => fake()->sentence(),
            'type' => 'native',
            'status' => 'active',
            'connection_status' => 'n/a',
            'connection_config' => null,
            'created_by' => null,
        ];
    }
}
