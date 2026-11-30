<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\Module;
use App\Models\ModuleRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ModuleRecord>
 */
class ModuleRecordFactory extends Factory
{
    public function definition(): array
    {
        return [
            'module_id' => Module::factory(),
            'department_id' => Department::factory(),
            'assigned_to' => null,
            'aggregate_key' => 'REC-'.fake()->unique()->numberBetween(1000, 9999),
            'status' => 'open',
            'payload' => ['note' => fake()->sentence()],
            'source' => 'manual',
        ];
    }
}
