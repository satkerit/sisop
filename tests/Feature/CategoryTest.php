<?php

use App\Exceptions\ConflictException;
use App\Models\Sop;
use App\Models\SopCategory;
use App\Services\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('returns category tree for any authenticated user', function () {
    $root = SopCategory::factory()->create(['name' => 'Operasional', 'slug' => 'operasional']);
    $child = SopCategory::factory()->create(['name' => 'Gudang', 'slug' => 'gudang', 'parent_id' => $root->id]);
    SopCategory::factory()->create(['name' => 'Keuangan', 'slug' => 'keuangan']);

    Sanctum::actingAs(makeUser('viewer'));

    $response = $this->getJson('/api/v1/categories')->assertOk();

    $response->assertJsonPath('success', true);
    $data = $response->json('data');

    expect($data)->toHaveCount(2);

    $operasional = collect($data)->firstWhere('id', $root->id);
    expect($operasional['children'])->toHaveCount(1);
    expect($operasional['children'][0]['id'])->toBe($child->id);
});

it('requires authentication to view categories', function () {
    $this->getJson('/api/v1/categories')->assertUnauthorized();
});

it('creates category with generated unique slug and logs activity', function () {
    $qa = makeUser('qa');
    Sanctum::actingAs($qa);

    $this->postJson('/api/v1/categories', ['name' => 'Keselamatan Kerja'])
        ->assertCreated()
        ->assertJsonPath('data.slug', 'keselamatan-kerja');

    $this->postJson('/api/v1/categories', ['name' => 'Keselamatan Kerja'])
        ->assertCreated()
        ->assertJsonPath('data.slug', 'keselamatan-kerja-2');

    expect(SopCategory::where('slug', 'keselamatan-kerja-2')->exists())->toBeTrue();
    $this->assertDatabaseHas('activity_log', ['log_name' => 'category', 'event' => 'created']);
});

it('creates sub-category under an existing parent', function () {
    $parent = SopCategory::factory()->create();
    Sanctum::actingAs(makeUser('qa'));

    $this->postJson('/api/v1/categories', [
        'parent_id' => $parent->id,
        'name' => 'Sub Kategori',
        'slug' => 'sub-kategori',
        'description' => 'Deskripsi sub kategori',
    ])->assertCreated()
        ->assertJsonPath('data.parent_id', $parent->id)
        ->assertJsonPath('data.slug', 'sub-kategori');
});

it('validates category payload', function () {
    Sanctum::actingAs(makeUser('qa'));

    $this->postJson('/api/v1/categories', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['name']);

    $this->postJson('/api/v1/categories', [
        'name' => 'Kategori',
        'parent_id' => 99999,
    ])->assertStatus(422)->assertJsonValidationErrors(['parent_id']);

    $this->postJson('/api/v1/categories', [
        'name' => 'Kategori',
        'slug' => 'slug tidak valid!',
    ])->assertStatus(422)->assertJsonValidationErrors(['slug']);
});

it('forbids non manager roles from creating or updating categories', function (string $role) {
    Sanctum::actingAs(makeUser($role));

    $this->postJson('/api/v1/categories', ['name' => 'Baru'])->assertForbidden();

    $category = SopCategory::factory()->create();
    $this->putJson("/api/v1/categories/{$category->id}", ['name' => 'Ubah'])->assertForbidden();
})->with(['viewer', 'author']);

it('allows qa to update a category and validates unique slug ignoring itself', function () {
    Sanctum::actingAs(makeUser('qa'));
    $category = SopCategory::factory()->create(['name' => 'Lama', 'slug' => 'lama']);
    $other = SopCategory::factory()->create(['slug' => 'lain']);

    $this->putJson("/api/v1/categories/{$category->id}", [
        'name' => 'Baru',
        'slug' => 'lama',
    ])->assertOk()->assertJsonPath('data.name', 'Baru')->assertJsonPath('data.slug', 'lama');

    $this->putJson("/api/v1/categories/{$category->id}", ['slug' => $other->slug])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['slug']);
});

it('rejects category parent cycle', function () {
    Sanctum::actingAs(makeUser('qa'));

    $root = SopCategory::factory()->create();
    $child = SopCategory::factory()->create(['parent_id' => $root->id]);
    $grandChild = SopCategory::factory()->create(['parent_id' => $child->id]);

    $this->putJson("/api/v1/categories/{$root->id}", ['parent_id' => $root->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['parent_id']);

    $this->putJson("/api/v1/categories/{$root->id}", ['parent_id' => $grandChild->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['parent_id']);

    expect($root->refresh()->parent_id)->toBeNull();
});

it('service throws conflict when assigning a cyclic parent', function () {
    $root = SopCategory::factory()->create();
    $child = SopCategory::factory()->create(['parent_id' => $root->id]);

    expect(fn () => app(CategoryService::class)->update($root, ['parent_id' => $child->id]))
        ->toThrow(ConflictException::class);
});

it('deletes an empty leaf category only by super-admin', function () {
    $category = SopCategory::factory()->create();

    Sanctum::actingAs(makeUser('qa'));
    $this->deleteJson("/api/v1/categories/{$category->id}")->assertForbidden();

    Sanctum::actingAs(makeUser('super-admin'));
    $this->deleteJson("/api/v1/categories/{$category->id}")->assertNoContent();

    $this->assertDatabaseMissing('sop_categories', ['id' => $category->id]);
});

it('refuses to delete category with children or used by SOP', function () {
    Sanctum::actingAs(makeUser('super-admin'));

    $parent = SopCategory::factory()->create();
    SopCategory::factory()->create(['parent_id' => $parent->id]);

    $this->deleteJson("/api/v1/categories/{$parent->id}")
        ->assertStatus(409)
        ->assertJsonPath('success', false);

    $leaf = SopCategory::factory()->create();
    $sop = Sop::factory()->create(['category_id' => $leaf->id]);
    $sop->delete();

    $this->deleteJson("/api/v1/categories/{$leaf->id}")->assertStatus(409);

    expect(SopCategory::whereKey($parent->id)->exists())->toBeTrue();
    expect(SopCategory::whereKey($leaf->id)->exists())->toBeTrue();
});

it('caches the category tree and invalidates it on mutation', function () {
    $service = app(CategoryService::class);

    expect(Cache::has(CategoryService::TREE_CACHE_KEY))->toBeFalse();
    $service->tree();
    expect(Cache::has(CategoryService::TREE_CACHE_KEY))->toBeTrue();

    $service->create(['name' => 'Kategori Cache']);
    expect(Cache::has(CategoryService::TREE_CACHE_KEY))->toBeFalse();

    $tree = $service->tree();
    expect(collect($tree)->pluck('name'))->toContain('Kategori Cache');
});
