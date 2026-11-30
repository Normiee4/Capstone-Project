<?php

namespace Database\Factories;

use App\Models\Module;
use App\Models\ModuleField;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ModuleField>
 */
class ModuleFieldFactory extends Factory
{
    public function definition(): array
    {
        return [
            'module_id' => Module::factory(),
            'field_name' => fake()->unique()->slug(2, '_'),
            'field_type' => 'text',
            'is_required' => false,
            'enum_options' => null,
            'sort_order' => 0,
        ];
    }
}
