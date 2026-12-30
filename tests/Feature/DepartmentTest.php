<?php

use App\Models\Department;
use App\Models\Sop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('lists departments for authenticated users', function () {
    Department::factory()->count(3)->create();
    Sanctum::actingAs(makeUser('viewer', ['department_id' => null]));

    $this->getJson('/api/v1/departments')
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

it('creates, updates and deletes a department as super-admin', function () {
    Sanctum::actingAs(makeUser('super-admin'));

    $response = $this->postJson('/api/v1/departments', [
        'name' => 'Quality Assurance',
        'code' => 'qa',
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Quality Assurance')
        ->assertJsonPath('data.code', 'QA');

    $id = $response->json('data.id');

    $this->putJson("/api/v1/departments/{$id}", [
        'name' => 'Quality Control',
        'code' => 'QC',
    ])->assertOk()
        ->assertJsonPath('data.name', 'Quality Control')
        ->assertJsonPath('data.code', 'QC');

    $this->deleteJson("/api/v1/departments/{$id}")->assertNoContent();

    $this->assertDatabaseMissing('departments', ['id' => $id]);
    $this->assertDatabaseHas('activity_log', ['log_name' => 'department', 'event' => 'deleted']);
});

it('forbids non super-admin from managing departments', function () {
    Sanctum::actingAs(makeUser('qa'));

    $this->postJson('/api/v1/departments', ['name' => 'Baru', 'code' => 'NEW'])->assertForbidden();

    $department = Department::factory()->create();
    $this->putJson("/api/v1/departments/{$department->id}", ['name' => 'Ubah'])->assertForbidden();
    $this->deleteJson("/api/v1/departments/{$department->id}")->assertForbidden();
});

it('validates department uniqueness and code format', function () {
    Sanctum::actingAs(makeUser('super-admin'));
    $existing = Department::factory()->create(['name' => 'Divisi Lama', 'code' => 'OLD']);

    $this->postJson('/api/v1/departments', [])->assertStatus(422)->assertJsonValidationErrors(['name', 'code']);

    $this->postJson('/api/v1/departments', ['name' => $existing->name, 'code' => 'BARU'])
        ->assertStatus(422)->assertJsonValidationErrors(['name']);

    $this->postJson('/api/v1/departments', ['name' => 'Divisi Baru', 'code' => 'OLD'])
        ->assertStatus(422)->assertJsonValidationErrors(['code']);

    $this->postJson('/api/v1/departments', ['name' => 'Divisi Baru', 'code' => 'kode salah'])
        ->assertStatus(422)->assertJsonValidationErrors(['code']);

    $this->putJson("/api/v1/departments/{$existing->id}", ['name' => 'Divisi Lama', 'code' => 'OLD'])
        ->assertOk();
});

it('refuses to delete department used by users or SOPs', function () {
    Sanctum::actingAs(makeUser('super-admin'));

    $withUser = Department::factory()->create();
    User::factory()->create(['department_id' => $withUser->id]);

    $this->deleteJson("/api/v1/departments/{$withUser->id}")
        ->assertStatus(409)
        ->assertJsonPath('success', false);

    $withSop = Department::factory()->create();
    $sop = Sop::factory()->create(['department_id' => $withSop->id]);
    $sop->delete();

    $this->deleteJson("/api/v1/departments/{$withSop->id}")->assertStatus(409);

    expect(Department::whereKey($withUser->id)->exists())->toBeTrue();
    expect(Department::whereKey($withSop->id)->exists())->toBeTrue();
});
