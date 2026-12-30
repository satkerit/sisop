<?php

use App\Enums\SopVersionStatus;
use App\Models\Department;
use App\Models\Sop;
use App\Models\SopCategory;
use App\Models\SopVersion;
use App\Services\SopService;
use App\Services\VersioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function sopPayload(array $overrides = []): array
{
    return [
        'sop_code' => 'SOP-IT-001',
        'title' => 'Prosedur Backup Server',
        'description' => 'Panduan pencadangan data harian.',
        'category_id' => SopCategory::factory()->create()->id,
        'department_id' => Department::factory()->create()->id,
        'requires_acknowledgement' => false,
        'content' => '<p>Langkah pencadangan harian.</p>',
        'effective_date' => '2026-02-01',
        'review_due_date' => '2027-02-01',
        ...$overrides,
    ];
}

it('creates a SOP with draft version 1.0 and logs activity', function (string $role) {
    $actor = makeUser($role);
    Sanctum::actingAs($actor);

    $payload = sopPayload();

    $response = $this->postJson('/api/v1/sops', $payload)
        ->assertCreated()
        ->assertJsonPath('data.sop_code', 'SOP-IT-001')
        ->assertJsonPath('data.title', 'Prosedur Backup Server')
        ->assertJsonPath('data.current_version_id', null)
        ->assertJsonPath('data.versions.0.version_number', '1.0')
        ->assertJsonPath('data.versions.0.approval_status', 'draft');

    $sop = Sop::where('sop_code', 'SOP-IT-001')->firstOrFail();
    expect($sop->versions)->toHaveCount(1);
    expect($sop->versions[0]->created_by)->toBe($actor->id);
    expect($sop->created_by)->toBe($actor->id);

    $this->assertDatabaseHas('activity_log', [
        'log_name' => 'sop',
        'event' => 'created',
        'subject_id' => $sop->id,
    ]);
})->with(['super-admin', 'qa', 'author']);

it('forbids viewer from creating a SOP', function () {
    Sanctum::actingAs(makeUser('viewer'));

    $this->postJson('/api/v1/sops', sopPayload())->assertForbidden();
});

it('sanitizes rich html content when creating a SOP', function () {
    Sanctum::actingAs(makeUser('author'));

    $payload = sopPayload([
        'content' => '<h2>Judul</h2><p onclick="alert(1)">Aman</p><script>alert(1)</script>'
            .'<iframe src="https://evil.test"></iframe><img src="https://evil.test/x.png">'
            .'<a href="javascript:alert(1)">jahat</a><a href="https://example.com" target="_blank">tautan</a>',
    ]);

    $this->postJson('/api/v1/sops', $payload)->assertCreated();

    $content = SopVersion::firstOrFail()->content;

    expect($content)->toContain('<h2>Judul</h2>')
        ->toContain('Aman')
        ->toContain('href="https://example.com"')
        ->toContain('rel="noopener noreferrer"')
        ->not->toContain('<script')
        ->not->toContain('alert(1)')
        ->not->toContain('<iframe')
        ->not->toContain('<img')
        ->not->toContain('javascript:')
        ->not->toContain('onclick');
});

it('validates SOP payload', function () {
    Sanctum::actingAs(makeUser('author'));

    $this->postJson('/api/v1/sops', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['sop_code', 'title', 'category_id', 'department_id']);

    $this->postJson('/api/v1/sops', sopPayload(['sop_code' => 'sop it 001']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['sop_code']);

    $this->postJson('/api/v1/sops', sopPayload(['sop_code' => 'SOP-IT-002', 'category_id' => 99999]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['category_id']);

    Sanctum::actingAs(makeUser('author'));
    $existing = Sop::factory()->create(['sop_code' => 'SOP-DUP-001']);

    $this->postJson('/api/v1/sops', sopPayload(['sop_code' => $existing->sop_code]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['sop_code']);
});

it('only allows qa or super-admin to set requires_acknowledgement on create', function () {
    Sanctum::actingAs(makeUser('author'));
    $this->postJson('/api/v1/sops', sopPayload(['requires_acknowledgement' => true]))
        ->assertForbidden();

    Sanctum::actingAs(makeUser('qa'));
    $this->postJson('/api/v1/sops', sopPayload(['sop_code' => 'SOP-QA-001', 'requires_acknowledgement' => true]))
        ->assertCreated()
        ->assertJsonPath('data.requires_acknowledgement', true);
});

it('shows SOP detail with different version visibility per role', function () {
    $author = makeUser('author');
    $category = SopCategory::factory()->create();
    $department = Department::factory()->create();
    $sop = Sop::factory()->create([
        'created_by' => $author->id,
        'category_id' => $category->id,
        'department_id' => $department->id,
    ]);
    $draft = SopVersion::factory()->create([
        'sop_id' => $sop->id,
        'version_number' => '1.0',
        'approval_status' => SopVersionStatus::Draft,
        'created_by' => $author->id,
    ]);
    $published = SopVersion::factory()->create([
        'sop_id' => $sop->id,
        'version_number' => '0.9',
        'approval_status' => SopVersionStatus::Published,
        'created_by' => $author->id,
    ]);
    $sop->update(['current_version_id' => $published->id]);

    Sanctum::actingAs(makeUser('author'));
    $this->getJson("/api/v1/sops/{$sop->id}")
        ->assertOk()
        ->assertJsonCount(2, 'data.versions')
        ->assertJsonPath('data.current_version.id', $published->id);

    Sanctum::actingAs(makeUser('viewer'));
    $this->getJson("/api/v1/sops/{$sop->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data.versions')
        ->assertJsonPath('data.versions.0.id', $published->id)
        ->assertJsonPath('data.versions.0.approval_status', 'published');
});

it('hides SOP without published version from viewer', function () {
    $sop = Sop::factory()->create();
    SopVersion::factory()->create(['sop_id' => $sop->id, 'approval_status' => SopVersionStatus::Draft]);

    Sanctum::actingAs(makeUser('viewer'));

    $this->getJson("/api/v1/sops/{$sop->id}")->assertForbidden();
});

it('updates SOP metadata and guards requires_acknowledgement flag', function () {
    $author = makeUser('author');
    $sop = Sop::factory()->create(['created_by' => $author->id, 'requires_acknowledgement' => false]);
    $newCategory = SopCategory::factory()->create();

    Sanctum::actingAs($author);

    $this->patchJson("/api/v1/sops/{$sop->id}", [
        'title' => 'Judul Diperbarui',
        'category_id' => $newCategory->id,
    ])->assertOk()
        ->assertJsonPath('data.title', 'Judul Diperbarui')
        ->assertJsonPath('data.category_id', $newCategory->id);

    $this->patchJson("/api/v1/sops/{$sop->id}", ['requires_acknowledgement' => true])
        ->assertForbidden();

    $this->patchJson("/api/v1/sops/{$sop->id}", ['requires_acknowledgement' => false])
        ->assertOk();

    Sanctum::actingAs(makeUser('qa'));
    $this->patchJson("/api/v1/sops/{$sop->id}", ['requires_acknowledgement' => true])
        ->assertOk()
        ->assertJsonPath('data.requires_acknowledgement', true);

    $this->assertDatabaseHas('activity_log', ['log_name' => 'sop', 'event' => 'updated', 'subject_id' => $sop->id]);
});

it('forbids viewer from updating a SOP', function () {
    $sop = makePublishedSop(makeUser('qa'))['sop'];

    Sanctum::actingAs(makeUser('viewer'));

    $this->patchJson("/api/v1/sops/{$sop->id}", ['title' => 'X'])->assertForbidden();
});

it('soft deletes a SOP and only super-admin can restore it', function () {
    $sop = Sop::factory()->create();

    Sanctum::actingAs(makeUser('author'));
    $this->deleteJson("/api/v1/sops/{$sop->id}")->assertForbidden();

    Sanctum::actingAs(makeUser('qa'));
    $this->deleteJson("/api/v1/sops/{$sop->id}")->assertNoContent();
    expect(Sop::withTrashed()->find($sop->id)->trashed())->toBeTrue();

    $this->getJson("/api/v1/sops/{$sop->id}")->assertNotFound();
    $this->postJson("/api/v1/sops/{$sop->id}/restore")->assertForbidden();

    Sanctum::actingAs(makeUser('super-admin'));
    $this->postJson("/api/v1/sops/{$sop->id}/restore")
        ->assertOk()
        ->assertJsonPath('data.id', $sop->id);

    expect(Sop::find($sop->id)->trashed())->toBeFalse();
    $this->assertDatabaseHas('activity_log', ['log_name' => 'sop', 'event' => 'restored', 'subject_id' => $sop->id]);
});

it('lists SOPs with filters and pagination metadata', function () {
    $categoryA = SopCategory::factory()->create();
    $categoryB = SopCategory::factory()->create();
    $departmentA = Department::factory()->create();
    $departmentB = Department::factory()->create();

    $sopA = makePublishedSop(makeUser('qa'), $departmentA, [
        'category_id' => $categoryA->id,
        'requires_acknowledgement' => true,
    ])['sop'];
    $sopB = makePublishedSop(makeUser('qa'), $departmentB, [
        'category_id' => $categoryB->id,
        'requires_acknowledgement' => false,
    ])['sop'];

    Sanctum::actingAs(makeUser('viewer'));

    $this->getJson('/api/v1/sops?per_page=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.per_page', 1)
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.last_page', 2);

    $this->getJson('/api/v1/sops?category_id='.$categoryA->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $sopA->id);

    $this->getJson('/api/v1/sops?department_id='.$departmentB->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $sopB->id);

    $this->getJson('/api/v1/sops?requires_acknowledgement=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $sopA->id);

    $this->getJson('/api/v1/sops?requires_acknowledgement=0')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $sopB->id);
});

it('filters by version status according to role', function () {
    $author = makeUser('author');
    $published = makePublishedSop($author)['sop'];

    $draftSop = Sop::factory()->create(['created_by' => $author->id]);
    SopVersion::factory()->create([
        'sop_id' => $draftSop->id,
        'approval_status' => SopVersionStatus::Draft,
    ]);

    Sanctum::actingAs($author);
    $this->getJson('/api/v1/sops?status=draft')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $draftSop->id);

    Sanctum::actingAs(makeUser('viewer'));
    $this->getJson('/api/v1/sops?status=draft')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->getJson('/api/v1/sops?status=published')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $published->id);
});

it('clamps per_page between 1 and 100', function () {
    Sanctum::actingAs(makeUser('viewer'));

    $this->getJson('/api/v1/sops?per_page=500')->assertOk()->assertJsonPath('meta.per_page', 100);
    $this->getJson('/api/v1/sops?per_page=0')->assertOk()->assertJsonPath('meta.per_page', 1);
    $this->getJson('/api/v1/sops?per_page=abc')->assertOk()->assertJsonPath('meta.per_page', 15);
});

it('caches category tree only as needed while listing sops', function () {
    Sanctum::actingAs(makeUser('viewer'));

    $this->getJson('/api/v1/sops')->assertOk();
    expect(Cache::has('categories.tree'))->toBeFalse();
});

it('caches SOP list summary and invalidates it on changes', function () {
    $author = makeUser('author');
    $qa = makeUser('qa');
    $sops = app(SopService::class);
    $versions = app(VersioningService::class);

    expect($sops->summary($author))->toBe([
        'total' => 0,
        'published' => 0,
        'requires_acknowledgement' => 0,
    ]);
    expect(Cache::has(SopService::summaryCacheKey('internal')))->toBeTrue();

    $sop = $sops->create(sopPayload(['sop_code' => 'SOP-CACHE-001']), $author);
    expect(Cache::has(SopService::summaryCacheKey('internal')))->toBeFalse();

    $version = $sop->versions()->firstOrFail();
    $versions->submit($version, $author);
    $versions->approve($version->refresh(), $qa);
    $versions->publish($version->refresh(), $qa, '2026-03-01');

    expect(Cache::has(SopService::summaryCacheKey('internal')))->toBeFalse();
    expect($sops->summary($author))->toMatchArray([
        'total' => 1,
        'published' => 1,
        'requires_acknowledgement' => 0,
    ]);

    $viewer = makeUser('viewer');
    expect($sops->summary($viewer))->toMatchArray(['total' => 1, 'published' => 1]);
    expect(Cache::has(SopService::summaryCacheKey('viewer')))->toBeTrue();

    $sops->update($sop->refresh(), ['requires_acknowledgement' => true], $qa);

    expect(Cache::has(SopService::summaryCacheKey('internal')))->toBeFalse();
    expect(Cache::has(SopService::summaryCacheKey('viewer')))->toBeFalse();
    expect($sops->summary($viewer)['requires_acknowledgement'])->toBe(1);
});
