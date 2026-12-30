<?php

use App\Enums\RoleEnum;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('seeds all roles and permissions', function () {
    $this->seed(RolePermissionSeeder::class);

    expect(Role::query()->pluck('name')->sort()->values()->all())
        ->toBe(collect(RoleEnum::cases())->map->value->sort()->values()->all());

    expect(Permission::query()->count())->toBe(count(RoleEnum::allPermissions()));
});

it('assigns permissions per role according to the enum', function (RoleEnum $roleEnum) {
    $role = Role::findByName($roleEnum->value, 'web');

    $actual = $role->permissions->pluck('name')->sort()->values()->all();
    $expected = collect($roleEnum->permissions())->sort()->values()->all();

    expect($actual)->toBe($expected);
})->with(fn () => RoleEnum::cases());

it('creates users with role states through the factory', function () {
    $superAdmin = makeUser('super-admin');
    $qa = makeUser('qa');
    $author = makeUser('author');
    $viewer = makeUser('viewer');

    expect($superAdmin->hasRole('super-admin'))->toBeTrue();
    expect($qa->hasRole('qa'))->toBeTrue();
    expect($author->hasRole('author'))->toBeTrue();
    expect($viewer->hasRole('viewer'))->toBeTrue();

    expect($viewer->can('sops.view'))->toBeTrue();
    expect($viewer->can('sops.create'))->toBeFalse();
    expect($viewer->can('versions.approve'))->toBeFalse();
    expect($author->can('sops.create'))->toBeTrue();
    expect($author->can('versions.approve'))->toBeFalse();
    expect($qa->can('versions.approve'))->toBeTrue();
    expect($qa->can('users.manage'))->toBeFalse();
});

it('grants super-admin every ability through gate before', function () {
    $superAdmin = makeUser('super-admin');

    expect(Gate::forUser($superAdmin)->allows('users.manage'))->toBeTrue();
    expect(Gate::forUser($superAdmin)->allows('some.undefined.ability'))->toBeTrue();
});

it('does not grant undefined abilities to non super-admin users', function () {
    $qa = makeUser('qa');

    expect(Gate::forUser($qa)->allows('users.manage'))->toBeFalse();
    expect(Gate::forUser($qa)->allows('versions.approve'))->toBeTrue();
});

it('syncs roles for a user', function () {
    $user = makeUser('viewer');

    $user->syncRoles(['author']);

    expect($user->refresh()->hasRole('author'))->toBeTrue();
    expect($user->hasRole('viewer'))->toBeFalse();
});

it('marks internal roles correctly', function () {
    expect(makeUser('super-admin')->isInternal())->toBeTrue();
    expect(makeUser('qa')->isInternal())->toBeTrue();
    expect(makeUser('author')->isInternal())->toBeTrue();
    expect(makeUser('viewer')->isInternal())->toBeFalse();
});

it('rejects access to permission protected routes for users lacking permission', function () {
    $viewer = makeUser('viewer', ['email' => 'matrix-viewer@sisop.local', 'password' => 'password']);

    $token = $viewer->createToken('pest')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/v1/users')
        ->assertForbidden();

    $user = User::find($viewer->id);
    expect($user->can('users.view'))->toBeFalse();
});
