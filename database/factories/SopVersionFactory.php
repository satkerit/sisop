<?php

namespace Database\Factories;

use App\Enums\SopVersionStatus;
use App\Models\Sop;
use App\Models\SopVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SopVersion>
 */
class SopVersionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'sop_id' => Sop::factory(),
            'version_number' => '1.0',
            'content' => '<p>'.fake()->paragraph().'</p>',
            'changelog' => fake()->sentence(),
            'approval_status' => SopVersionStatus::Draft,
            'effective_date' => now()->toDateString(),
            'review_due_date' => now()->addYear()->toDateString(),
            'created_by' => User::factory(),
        ];
    }
}
