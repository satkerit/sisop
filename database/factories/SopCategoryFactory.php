<?php

namespace Database\Factories;

use App\Models\SopCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SopCategory>
 */
class SopCategoryFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Kategori '.fake()->unique()->words(2, true);

        return [
            'parent_id' => null,
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numerify('###'),
            'description' => fake()->sentence(),
        ];
    }
}
