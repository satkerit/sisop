<?php

use App\Enums\SopVersionStatus;
use App\Models\Department;
use App\Models\Sop;
use App\Models\SopVersion;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->beforeEach(function (): void {
        $this->seed(RolePermissionSeeder::class);
    })
    ->in('Feature');

function seedRbac(): void
{
    test()->seed(RolePermissionSeeder::class);
}

/**
 * Buat pengguna dengan role tertentu. RBAC di-seed otomatis bila belum tersedia.
 *
 * @param  array<string, mixed>  $attributes
 */
function makeUser(string $role = 'viewer', array $attributes = []): User
{
    if (! Role::query()->where('name', $role)->exists()) {
        seedRbac();
    }

    $state = match ($role) {
        'super-admin' => 'superAdmin',
        'qa' => 'qa',
        'author' => 'author',
        'viewer' => 'viewer',
        default => null,
    };

    $factory = User::factory();

    if ($state !== null) {
        $factory = $factory->{$state}();
    }

    return $factory->create($attributes);
}

/**
 * Buat SOP dengan versi published aktif.
 *
 * @param  array<string, mixed>  $sopAttributes
 * @param  array<string, mixed>  $versionAttributes
 * @return array{sop: Sop, version: SopVersion}
 */
function makePublishedSop(
    User $creator,
    ?Department $department = null,
    array $sopAttributes = [],
    array $versionAttributes = [],
): array {
    $department ??= Department::factory()->create();

    $sop = Sop::factory()->create([
        'created_by' => $creator->id,
        'department_id' => $department->id,
        ...$sopAttributes,
    ]);

    $version = SopVersion::factory()->create([
        'sop_id' => $sop->id,
        'version_number' => '1.0',
        'approval_status' => SopVersionStatus::Published,
        'created_by' => $creator->id,
        'approved_by' => $creator->id,
        'approved_at' => now(),
        'published_at' => now(),
        ...$versionAttributes,
    ]);

    $sop->update(['current_version_id' => $version->id]);

    return ['sop' => $sop->refresh(), 'version' => $version->refresh()];
}
