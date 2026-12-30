<?php

namespace Database\Factories;

use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Department>
 */
class DepartmentFactory extends Factory
{
    public function definition(): array
    {
        $word = fake()->unique()->lexify('????????');

        return [
            'name' => 'Departemen '.ucfirst($word),
            'code' => strtoupper(substr($word, 0, 4)),
        ];
    }
}
