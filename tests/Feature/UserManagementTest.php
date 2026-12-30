<?php

use App\Enums\RoleEnum;
use App\Models\Department;
use App\Models\Sop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = makeUser('super-admin', [
        'name' => 'Super Admin',
        'email' => 'admin@sisop.local',
        'password' => 'password',
    ]);

    Sanctum::actingAs($this->admin);
});

it('restricts user and role management endpoints to super-admin', function () {
    $this->getJson('/api/v1/users')->assertOk();
    $this->getJson('/api/v1/roles')->assertOk();
    $this->getJson('/api/v1/permissions')->assertOk();

    foreach (['qa', 'author', 'viewer'] as $role) {
        $actor = makeUser($role);
        Sanctum::actingAs($actor);

        $this->getJson('/api/v1/users')->assertForbidden();
        $this->getJson('/api/v1/users/'.$this->admin->id)->assertForbidden();
        $this->postJson('/api/v1/users', ['name' => 'X'])->assertForbidden();
        $this->getJson('/api/v1/roles')->assertForbidden();
        $this->getJson('/api/v1/permissions')->assertForbidden();
    }
});

it('lists users with role, department, status, and search filters without leaking passwords', function () {
    $department = Department::factory()->create(['name' => 'Operasional']);
    $qa = makeUser('qa', ['name' => 'Budi QA', 'email' => 'budi@sisop.local', 'department_id' => $department->id]);
    $inactive = makeUser('viewer', ['name' => 'Siti Nonaktif', 'email' => 'siti@sisop.local', 'department_id' => $department->id, 'is_active' => false]);
    $author = makeUser('author', ['name' => 'Andi Author', 'email' => 'andi@sisop.local']);

    $all = $this->getJson('/api/v1/users')->assertOk()
        ->assertJsonPath('meta.total', 4)
        ->assertJsonStructure([
            'data' => [['id', 'name', 'email', 'department_id', 'department', 'is_active', 'roles', 'permissions', 'created_at', 'updated_at']],
            'meta' => ['current_page', 'per_page', 'total', 'last_page'],
        ]);

    expect($all->json('data.0'))->not->toHaveKey('password');
    expect($all->json('data.0'))->not->toHaveKey('remember_token');

    $byRole = $this->getJson('/api/v1/users?role=qa')->assertOk();
    expect($byRole->json('meta.total'))->toBe(1);
    expect($byRole->json('data.0.id'))->toBe($qa->id);
    expect($byRole->json('data.0.roles'))->toBe(['qa']);
    expect($byRole->json('data.0.department.id'))->toBe($department->id);

    $byDepartment = $this->getJson('/api/v1/users?department_id='.$department->id)->assertOk();
    expect(collect($byDepartment->json('data'))->pluck('id')->sort()->values()->all())->toBe(collect([$qa->id, $inactive->id])->sort()->values()->all());

    $byInactive = $this->getJson('/api/v1/users?is_active=0')->assertOk();
    expect($byInactive->json('meta.total'))->toBe(1);
    expect($byInactive->json('data.0.id'))->toBe($inactive->id);

    $byActive = $this->getJson('/api/v1/users?is_active=1')->assertOk();
    expect($byActive->json('meta.total'))->toBe(3);

    $bySearch = $this->getJson('/api/v1/users?search=budi')->assertOk();
    expect($bySearch->json('meta.total'))->toBe(1);
    expect($bySearch->json('data.0.id'))->toBe($qa->id);

    $byEmail = $this->getJson('/api/v1/users?search=andi@sisop')->assertOk();
    expect($byEmail->json('meta.total'))->toBe(1);
    expect($byEmail->json('data.0.id'))->toBe($author->id);

    $wildcard = $this->getJson('/api/v1/users?search='.urlencode('%'))->assertOk();
    expect($wildcard->json('meta.total'))->toBe(0);

    $paged = $this->getJson('/api/v1/users?per_page=2&page=2')->assertOk();
    expect($paged->json('data'))->toHaveCount(2);
    expect($paged->json('meta.current_page'))->toBe(2);
    expect($paged->json('meta.last_page'))->toBe(2);
});

it('shows a single user and returns 404 for unknown ids', function () {
    $target = makeUser('author', ['name' => 'Target User', 'email' => 'target@sisop.local']);

    $this->getJson('/api/v1/users/'.$target->id)
        ->assertOk()
        ->assertJsonPath('data.id', $target->id)
        ->assertJsonPath('data.email', 'target@sisop.local');

    $this->getJson('/api/v1/users/999999')->assertNotFound()->assertJsonPath('success', false);
});

it('creates a user with normalized email, hashed password, roles, and activity log', function () {
    $department = Department::factory()->create();

    $this->postJson('/api/v1/users', [])->assertStatus(422)
        ->assertJsonValidationErrors(['name', 'email', 'password']);

    $this->postJson('/api/v1/users', [
        'name' => 'Invalid',
        'email' => 'bukan-email',
        'password' => 'short',
        'department_id' => 99999,
        'roles' => ['tidak-ada'],
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['email', 'password', 'department_id', 'roles.0']);

    $response = $this->postJson('/api/v1/users', [
        'name' => '  Pengguna Baru  ',
        'email' => '  New.User@Sisop.Local  ',
        'password' => 'rahasia-123',
        'department_id' => $department->id,
        'is_active' => true,
        'roles' => ['qa', 'author'],
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Pengguna Baru')
        ->assertJsonPath('data.email', 'new.user@sisop.local')
        ->assertJsonPath('data.department.id', $department->id)
        ->assertJsonPath('data.is_active', true);

    $created = User::where('email', 'new.user@sisop.local')->firstOrFail();

    expect($response->json('data.id'))->toBe($created->id);
    expect($response->json('data'))->not->toHaveKey('password');
    expect(Hash::check('rahasia-123', $created->password))->toBeTrue();
    expect($created->hasRole('qa'))->toBeTrue();
    expect($created->hasRole('author'))->toBeTrue();
    expect($response->json('data.roles'))->toEqualCanonicalizing(['qa', 'author']);
    expect($response->json('data.permissions'))->toContain('versions.approve', 'sops.create');

    $this->assertDatabaseHas('activity_log', [
        'log_name' => 'user',
        'event' => 'created',
        'subject_id' => $created->id,
    ]);

    $this->postJson('/api/v1/users', [
        'name' => 'Duplikat',
        'email' => 'NEW.USER@sisop.local',
        'password' => 'rahasia-123',
    ])->assertStatus(422)->assertJsonValidationErrors(['email']);

    $inactive = $this->postJson('/api/v1/users', [
        'name' => 'Akun Nonaktif',
        'email' => 'nonaktif.baru@sisop.local',
        'password' => 'password123',
        'is_active' => false,
    ])->assertCreated();

    expect($inactive->json('data.is_active'))->toBeFalse();
    expect($inactive->json('data.roles'))->toBe([]);
    expect($inactive->json('data.department'))->toBeNull();
});

it('updates users, preserves blank password, and prevents self deactivation', function () {
    $department = Department::factory()->create();
    $target = makeUser('viewer', ['password' => 'password-lama']);

    $this->putJson('/api/v1/users/'.$target->id, [
        'name' => 'Nama Diperbarui',
        'email' => 'diperbarui@sisop.local',
        'department_id' => $department->id,
        'is_active' => false,
        'password' => '',
    ])->assertOk()
        ->assertJsonPath('data.name', 'Nama Diperbarui')
        ->assertJsonPath('data.email', 'diperbarui@sisop.local')
        ->assertJsonPath('data.department_id', $department->id)
        ->assertJsonPath('data.is_active', false);

    $target->refresh();
    expect(Hash::check('password-lama', $target->password))->toBeTrue();

    $this->assertDatabaseHas('activity_log', [
        'log_name' => 'user',
        'event' => 'updated',
        'subject_id' => $target->id,
    ]);

    $this->putJson('/api/v1/users/'.$target->id, ['password' => 'password-baru-123'])->assertOk();
    expect(Hash::check('password-baru-123', $target->refresh()->password))->toBeTrue();

    // Email milik pengguna lain ditolak, email sendiri boleh.
    $other = makeUser('viewer', ['email' => 'other@sisop.local']);
    $this->putJson('/api/v1/users/'.$target->id, ['email' => $other->email])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email']);
    $this->putJson('/api/v1/users/'.$target->id, ['email' => $target->email])->assertOk();

    // Admin tidak dapat menonaktifkan diri sendiri.
    $this->putJson('/api/v1/users/'.$this->admin->id, ['is_active' => false])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['is_active']);
    expect($this->admin->refresh()->is_active)->toBeTrue();
});

it('syncs roles with validation and protects the super-admin from self-demotion', function () {
    $target = makeUser('viewer');

    $this->putJson('/api/v1/users/'.$target->id.'/roles', ['roles' => ['qa', 'author']])
        ->assertOk();

    $target->refresh();
    expect($target->hasRole(['qa', 'author']))->toBeTrue();
    expect($target->hasRole('viewer'))->toBeFalse();

    $this->assertDatabaseHas('activity_log', [
        'log_name' => 'user',
        'event' => 'roles_synced',
        'subject_id' => $target->id,
    ]);

    $this->putJson('/api/v1/users/'.$target->id.'/roles', ['roles' => []])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['roles']);

    $this->putJson('/api/v1/users/'.$target->id.'/roles', ['roles' => ['superadmin']])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['roles.0']);

    $this->putJson('/api/v1/users/'.$this->admin->id.'/roles', ['roles' => ['qa']])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['roles']);
    expect($this->admin->refresh()->hasRole('super-admin'))->toBeTrue();

    $this->putJson('/api/v1/users/'.$this->admin->id.'/roles', ['roles' => ['super-admin', 'qa']])
        ->assertOk();
    expect($this->admin->refresh()->hasAllRoles(['super-admin', 'qa']))->toBeTrue();
});

it('deletes users without history and rejects self deletion or users with history', function () {
    $fresh = makeUser('viewer', ['email' => 'fresh@sisop.local']);

    $this->deleteJson('/api/v1/users/'.$fresh->id)->assertNoContent();
    $this->assertDatabaseMissing('users', ['id' => $fresh->id]);
    $this->assertDatabaseHas('activity_log', [
        'log_name' => 'user',
        'event' => 'deleted',
    ]);

    $this->deleteJson('/api/v1/users/'.$this->admin->id)
        ->assertStatus(409)
        ->assertJsonPath('success', false);

    // Pengguna dengan riwayat SOP tidak boleh dihapus.
    $author = makeUser('author');
    Sop::factory()->create(['created_by' => $author->id]);

    $this->deleteJson('/api/v1/users/'.$author->id)
        ->assertStatus(409)
        ->assertJsonPath('success', false);

    $acknowledger = makeUser('viewer');
    $qa = makeUser('qa');
    ['version' => $version] = makePublishedSop($qa, null, ['requires_acknowledgement' => true]);
    Sanctum::actingAs($acknowledger);
    $this->postJson("/api/v1/versions/{$version->id}/acknowledge")->assertCreated();
    Sanctum::actingAs($this->admin);
    $this->deleteJson('/api/v1/users/'.$acknowledger->id)->assertStatus(409);

    expect(User::whereKey([$this->admin->id, $author->id, $acknowledger->id])->count())->toBe(3);
});

it('returns roles and permission matrix', function () {
    $qa = makeUser('qa');

    $roles = $this->getJson('/api/v1/roles')->assertOk();
    $byName = collect($roles->json('data'))->keyBy('name');

    expect($byName->keys()->sort()->values()->all())->toBe(collect(RoleEnum::cases())->map->value->sort()->values()->all());
    expect($byName['qa']['users_count'])->toBe(1);
    expect($byName['qa']['permissions'])->toContain('versions.approve')->not->toContain('users.manage');
    expect($byName['super-admin']['permissions'])->toContain('users.manage', 'roles.manage');
    expect($byName['viewer']['permissions'])->toEqualCanonicalizing(RoleEnum::Viewer->permissions());

    $matrix = $this->getJson('/api/v1/permissions')->assertOk();
    $perRole = collect($matrix->json('data'))->keyBy('role');

    expect($perRole)->toHaveCount(4);
    expect($perRole['viewer']['permissions'])->toEqualCanonicalizing(RoleEnum::Viewer->permissions());
    expect($perRole['qa']['permissions'])->toEqualCanonicalizing(RoleEnum::Qa->permissions());
    expect($perRole['super-admin']['permissions'])->toHaveCount(count(RoleEnum::allPermissions()));

    expect($qa)->toBeInstanceOf(User::class);
});
