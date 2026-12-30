<?php

namespace Database\Factories;

use App\Enums\RoleEnum;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    public function superAdmin(): static
    {
        return $this->withRole(RoleEnum::SuperAdmin);
    }

    public function qa(): static
    {
        return $this->withRole(RoleEnum::Qa);
    }

    public function author(): static
    {
        return $this->withRole(RoleEnum::Author);
    }

    public function viewer(): static
    {
        return $this->withRole(RoleEnum::Viewer);
    }

    protected function withRole(RoleEnum $role): static
    {
        return $this->afterCreating(function (User $user) use ($role) {
            $roleModel = Role::findOrCreate($role->value, 'web');
            $user->syncRoles([$roleModel]);
        });
    }
}
