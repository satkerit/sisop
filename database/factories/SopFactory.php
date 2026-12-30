<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\Sop;
use App\Models\SopCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sop>
 */
class SopFactory extends Factory
{
    public function definition(): array
    {
        return [
            'category_id' => SopCategory::factory(),
            'department_id' => Department::factory(),
            'sop_code' => 'SOP-'.fake()->unique()->numerify('###'),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'current_version_id' => null,
            'requires_acknowledgement' => false,
            'created_by' => User::factory(),
        ];
    }
}
