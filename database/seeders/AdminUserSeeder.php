<?php

namespace Database\Seeders;

use App\Enums\RoleEnum;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $it = Department::query()->where('code', 'IT')->first();

        $accounts = [
            ['name' => 'Super Admin', 'email' => 'admin@sisop.local', 'role' => RoleEnum::SuperAdmin],
            ['name' => 'SOP Manager QA', 'email' => 'qa@sisop.local', 'role' => RoleEnum::Qa],
            ['name' => 'SOP Author', 'email' => 'author@sisop.local', 'role' => RoleEnum::Author],
            ['name' => 'Karyawan Viewer', 'email' => 'viewer@sisop.local', 'role' => RoleEnum::Viewer],
        ];

        foreach ($accounts as $account) {
            $user = User::query()->firstOrNew(['email' => $account['email']]);
            $user->forceFill([
                'name' => $account['name'],
                'department_id' => $it?->id,
                'password' => $user->exists ? $user->password : Hash::make('password'),
                'is_active' => true,
            ])->save();

            $user->syncRoles([$account['role']->value]);
        }
    }
}
