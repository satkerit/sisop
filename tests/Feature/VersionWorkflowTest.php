<?php

use App\Enums\SopVersionStatus;
use App\Models\Department;
use App\Models\Sop;
use App\Models\SopCategory;
use App\Models\SopVersion;
use App\Models\User;
use App\Services\VersioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * Buat SOP + draf versi 1.0 lewat API.
 *
 * @param  array<string, mixed>  $overrides
 * @return array{sop: Sop, version: SopVersion}
 */
function workflowSop(array $overrides = []): array
{
    static $sequence = 0;
    $sequence++;

    $response = test()->postJson('/api/v1/sops', [
        'sop_code' => 'SOP-WF-'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT),
        'title' => 'SOP Workflow '.$sequence,
        'category_id' => SopCategory::factory()->create()->id,
        'department_id' => Department::factory()->create()->id,
        'requires_acknowledgement' => false,
        'content' => '<p>Konten prosedur versi pertama.</p>',
        'effective_date' => '2026-03-01',
        'review_due_date' => '2027-03-01',
        ...$overrides,
    ])->assertCreated();

    $sop = Sop::findOrFail($response->json('data.id'));

    return ['sop' => $sop, 'version' => $sop->versions()->firstOrFail()];
}

/**
 * Jalankan submit → approve → publish untuk versi yang diberikan.
 */
function publishVersion(SopVersion $version, User $author, User $qa): SopVersion
{
    $base = "/api/v1/versions/{$version->id}";

    Sanctum::actingAs($author);
    test()->postJson("{$base}/submit")->assertOk();

    Sanctum::actingAs($qa);
    test()->postJson("{$base}/approve")->assertOk();
    test()->postJson("{$base}/publish")->assertOk();

    return $version->refresh();
}

it('completes happy path from draft to published', function () {
    $author = makeUser('author');
    $qa = makeUser('qa');
    Sanctum::actingAs($author);

    ['sop' => $sop, 'version' => $version] = workflowSop();

    $this->postJson("/api/v1/versions/{$version->id}/submit")
        ->assertOk()
        ->assertJsonPath('data.approval_status', 'in_review');

    $version->refresh();
    expect($version->approval_status)->toBe(SopVersionStatus::InReview);
    expect($version->submitted_at)->not->toBeNull();

    Sanctum::actingAs($qa);

    $this->postJson("/api/v1/versions/{$version->id}/approve")
        ->assertOk()
        ->assertJsonPath('data.approval_status', 'approved')
        ->assertJsonPath('data.approved_by', $qa->id);

    $this->postJson("/api/v1/versions/{$version->id}/publish", ['effective_date' => '2026-04-01'])
        ->assertOk()
        ->assertJsonPath('data.approval_status', 'published')
        ->assertJsonPath('data.effective_date', '2026-04-01');

    $sop->refresh();
    expect($sop->current_version_id)->toBe($version->id);
    expect($version->refresh()->published_at)->not->toBeNull();

    $this->assertDatabaseHas('activity_log', ['log_name' => 'version', 'event' => 'submitted', 'subject_id' => $version->id]);
    $this->assertDatabaseHas('activity_log', ['log_name' => 'version', 'event' => 'approved', 'subject_id' => $version->id]);
    $this->assertDatabaseHas('activity_log', ['log_name' => 'version', 'event' => 'published', 'subject_id' => $version->id]);
});

it('rejects every illegal status transition with 409', function () {
    $author = makeUser('author');
    $qa = makeUser('qa');
    Sanctum::actingAs($qa);

    ['version' => $draft] = workflowSop();

    // Dari draft: approve, reject, publish, archive ilegal.
    $this->postJson("/api/v1/versions/{$draft->id}/approve")->assertStatus(409);
    $this->postJson("/api/v1/versions/{$draft->id}/reject", ['rejection_note' => 'x'])->assertStatus(409);
    $this->postJson("/api/v1/versions/{$draft->id}/publish", ['effective_date' => '2026-04-01'])->assertStatus(409);
    $this->postJson("/api/v1/versions/{$draft->id}/archive")->assertStatus(409);

    // Draft → in_review, lalu submit dua kali ilegal.
    $this->postJson("/api/v1/versions/{$draft->id}/submit")->assertOk();
    $this->postJson("/api/v1/versions/{$draft->id}/submit")->assertStatus(409);
    $this->postJson("/api/v1/versions/{$draft->id}/publish", ['effective_date' => '2026-04-01'])->assertStatus(409);
    $this->postJson("/api/v1/versions/{$draft->id}/archive")->assertStatus(409);

    // In review → approved, lalu approve dua kali & reject setelah approved ilegal.
    $this->postJson("/api/v1/versions/{$draft->id}/approve")->assertOk();
    $this->postJson("/api/v1/versions/{$draft->id}/approve")->assertStatus(409);
    $this->postJson("/api/v1/versions/{$draft->id}/reject", ['rejection_note' => 'x'])->assertStatus(409);
    $this->postJson("/api/v1/versions/{$draft->id}/submit")->assertStatus(409);

    // Approved → published, lalu publish dua kali ilegal.
    $this->postJson("/api/v1/versions/{$draft->id}/publish", ['effective_date' => '2026-04-01'])->assertOk();
    $this->postJson("/api/v1/versions/{$draft->id}/publish", ['effective_date' => '2026-04-01'])->assertStatus(409);
    $this->postJson("/api/v1/versions/{$draft->id}/approve")->assertStatus(409);

    // Published → archived, lalu arsip ulang ilegal.
    $this->postJson("/api/v1/versions/{$draft->id}/archive")->assertOk();
    $this->postJson("/api/v1/versions/{$draft->id}/archive")->assertStatus(409);
});

it('rejects reject without note and allows reject then resubmit', function () {
    $author = makeUser('author');
    $qa = makeUser('qa');
    Sanctum::actingAs($author);

    ['version' => $version] = workflowSop();
    $this->postJson("/api/v1/versions/{$version->id}/submit")->assertOk();

    Sanctum::actingAs($qa);

    $this->postJson("/api/v1/versions/{$version->id}/reject", ['rejection_note' => '   '])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['rejection_note']);

    $this->postJson("/api/v1/versions/{$version->id}/reject", ['rejection_note' => 'Perbaiki langkah 2.'])
        ->assertOk()
        ->assertJsonPath('data.approval_status', 'rejected')
        ->assertJsonPath('data.rejection_note', 'Perbaiki langkah 2.');

    // Author boleh mengubah versi rejected lalu mengajukan ulang.
    Sanctum::actingAs($author);
    $this->patchJson("/api/v1/versions/{$version->id}", ['content' => '<p>Konten revisi.</p>'])
        ->assertOk();

    $this->postJson("/api/v1/versions/{$version->id}/submit")
        ->assertOk()
        ->assertJsonPath('data.approval_status', 'in_review');

    expect($version->refresh()->approval_status)->toBe(SopVersionStatus::InReview);
});

it('requires content or file before submitting', function () {
    $author = makeUser('author');
    Sanctum::actingAs($author);

    ['version' => $version] = workflowSop(['content' => null]);

    $this->postJson("/api/v1/versions/{$version->id}/submit")
        ->assertStatus(422)
        ->assertJsonValidationErrors(['content']);

    expect($version->refresh()->approval_status)->toBe(SopVersionStatus::Draft);
});

it('requires effective date when publishing', function () {
    $author = makeUser('author');
    $qa = makeUser('qa');
    Sanctum::actingAs($author);

    ['version' => $version] = workflowSop(['effective_date' => null, 'review_due_date' => null]);
    $this->postJson("/api/v1/versions/{$version->id}/submit")->assertOk();

    Sanctum::actingAs($qa);
    $this->postJson("/api/v1/versions/{$version->id}/approve")->assertOk();

    $this->postJson("/api/v1/versions/{$version->id}/publish")
        ->assertStatus(422)
        ->assertJsonValidationErrors(['effective_date']);

    $this->postJson("/api/v1/versions/{$version->id}/publish", ['effective_date' => '2026-05-01'])
        ->assertOk()
        ->assertJsonPath('data.effective_date', '2026-05-01');
});

it('enforces role permissions on workflow actions', function () {
    $author = makeUser('author');
    $qa = makeUser('qa');
    $viewer = makeUser('viewer');

    Sanctum::actingAs($author);
    ['version' => $version] = workflowSop();

    // Viewer tidak boleh submit.
    Sanctum::actingAs($viewer);
    $this->postJson("/api/v1/versions/{$version->id}/submit")->assertForbidden();

    // Author submit OK, tapi tidak boleh approve/reject/publish/archive.
    Sanctum::actingAs($author);
    $this->postJson("/api/v1/versions/{$version->id}/submit")->assertOk();
    $this->postJson("/api/v1/versions/{$version->id}/approve")->assertForbidden();
    $this->postJson("/api/v1/versions/{$version->id}/reject", ['rejection_note' => 'x'])->assertForbidden();
    $this->postJson("/api/v1/versions/{$version->id}/publish", ['effective_date' => '2026-04-01'])->assertForbidden();

    Sanctum::actingAs($qa);
    $this->postJson("/api/v1/versions/{$version->id}/approve")->assertOk();

    Sanctum::actingAs($author);
    $this->postJson("/api/v1/versions/{$version->id}/publish", ['effective_date' => '2026-04-01'])->assertForbidden();

    Sanctum::actingAs($qa);
    $this->postJson("/api/v1/versions/{$version->id}/publish", ['effective_date' => '2026-04-01'])->assertOk();

    Sanctum::actingAs($author);
    $this->postJson("/api/v1/versions/{$version->id}/archive")->assertForbidden();

    Sanctum::actingAs($viewer);
    $this->postJson("/api/v1/versions/{$version->id}/archive")->assertForbidden();
});

it('creates new minor and major versions from the published version', function () {
    $author = makeUser('author');
    $qa = makeUser('qa');
    Sanctum::actingAs($author);

    ['sop' => $sop, 'version' => $v1] = workflowSop();

    // Belum ada versi published → tidak boleh buat versi baru.
    $this->postJson("/api/v1/sops/{$sop->id}/versions", ['bump' => 'minor'])->assertStatus(409);

    publishVersion($v1, $author, $qa);

    Sanctum::actingAs($author);

    $this->postJson("/api/v1/sops/{$sop->id}/versions", ['bump' => 'minor'])
        ->assertCreated()
        ->assertJsonPath('data.version_number', '1.1')
        ->assertJsonPath('data.approval_status', 'draft')
        ->assertJsonPath('data.content', '<p>Konten prosedur versi pertama.</p>')
        ->assertJsonPath('data.changelog', null)
        ->assertJsonPath('data.effective_date', '2026-03-01')
        ->assertJsonPath('data.review_due_date', '2027-03-01');

    $v11 = SopVersion::where('sop_id', $sop->id)->where('version_number', '1.1')->firstOrFail();

    // Default bump = minor → 1.2.
    $this->postJson("/api/v1/sops/{$sop->id}/versions")
        ->assertCreated()
        ->assertJsonPath('data.version_number', '1.2');

    $this->postJson("/api/v1/sops/{$sop->id}/versions", ['bump' => 'major'])
        ->assertCreated()
        ->assertJsonPath('data.version_number', '2.0');

    $this->postJson("/api/v1/sops/{$sop->id}/versions", ['bump' => 'patch'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['bump']);

    expect($v11->approval_status)->toBe(SopVersionStatus::Draft);
});

it('computes next version number from the highest existing version', function () {
    $service = app(VersioningService::class);
    $author = makeUser('author');
    $sop = Sop::factory()->create(['created_by' => $author->id]);

    foreach (['1.0', '1.1', '1.4', '2.0'] as $number) {
        SopVersion::factory()->create(['sop_id' => $sop->id, 'version_number' => $number, 'created_by' => $author->id]);
    }

    expect($service->nextVersionNumber($sop, 'minor'))->toBe('2.1');
    expect($service->nextVersionNumber($sop, 'major'))->toBe('3.0');
});

it('requires a changelog when submitting a version above 1.0', function () {
    $author = makeUser('author');
    $qa = makeUser('qa');
    Sanctum::actingAs($author);

    ['sop' => $sop, 'version' => $v1] = workflowSop();
    publishVersion($v1, $author, $qa);

    Sanctum::actingAs($author);
    $newId = $this->postJson("/api/v1/sops/{$sop->id}/versions", ['bump' => 'minor'])->json('data.id');

    $this->postJson("/api/v1/versions/{$newId}/submit")
        ->assertStatus(422)
        ->assertJsonValidationErrors(['changelog']);

    $this->patchJson("/api/v1/versions/{$newId}", ['changelog' => 'Menambah langkah verifikasi.'])->assertOk();

    $this->postJson("/api/v1/versions/{$newId}/submit")->assertOk();
});

it('archives previous published version and updates current version when publishing a new one', function () {
    $author = makeUser('author');
    $qa = makeUser('qa');
    Sanctum::actingAs($author);

    ['sop' => $sop, 'version' => $v1] = workflowSop();
    publishVersion($v1, $author, $qa);

    Sanctum::actingAs($author);
    $newId = $this->postJson("/api/v1/sops/{$sop->id}/versions", ['bump' => 'minor'])->json('data.id');

    $this->patchJson("/api/v1/versions/{$newId}", [
        'content' => '<p>Konten versi 1.1 yang diperbarui.</p>',
        'changelog' => 'Pembaruan prosedur.',
    ])->assertOk();

    $v11 = SopVersion::findOrFail($newId);
    $published = publishVersion($v11, $author, $qa);

    expect($published->approval_status)->toBe(SopVersionStatus::Published);
    expect($v1->refresh()->approval_status)->toBe(SopVersionStatus::Archived);
    expect($sop->refresh()->current_version_id)->toBe($v11->id);
    expect(SopVersion::where('sop_id', $sop->id)->where('approval_status', 'published')->count())->toBe(1);

    $this->assertDatabaseHas('activity_log', [
        'log_name' => 'version',
        'event' => 'archived',
        'subject_id' => $v1->id,
    ]);

    // Viewer tetap bisa melihat versi lama (archived) dan versi baru (published).
    Sanctum::actingAs(makeUser('viewer'));
    $this->getJson("/api/v1/sops/{$sop->id}/versions")
        ->assertOk()
        ->assertJsonCount(2, 'data');

    expect(collect($this->getJson("/api/v1/sops/{$sop->id}/versions")->json('data'))->pluck('approval_status')->sort()->values()->all())
        ->toBe(['archived', 'published']);
});

it('hides unpublished versions from viewer on version index', function () {
    $author = makeUser('author');
    Sanctum::actingAs($author);

    ['sop' => $sop, 'version' => $v1] = workflowSop();
    publishVersion($v1, $author, makeUser('qa'));
    Sanctum::actingAs($author);
    $this->postJson("/api/v1/sops/{$sop->id}/versions", ['bump' => 'minor'])->assertCreated();

    Sanctum::actingAs(makeUser('viewer'));
    $this->getJson("/api/v1/sops/{$sop->id}/versions")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.version_number', '1.0');

    Sanctum::actingAs($author);
    $this->getJson("/api/v1/sops/{$sop->id}/versions")
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('updates drafts only while editable and sanitizes content', function () {
    $author = makeUser('author');
    $qa = makeUser('qa');
    Sanctum::actingAs($author);

    ['sop' => $sop, 'version' => $version] = workflowSop();

    $this->patchJson("/api/v1/versions/{$version->id}", [
        'content' => '<p>Baru</p><script>evil()</script>',
        'changelog' => 'Changelog awal',
        'effective_date' => '2026-06-01',
        'review_due_date' => '2027-06-01',
    ])->assertOk()
        ->assertJsonPath('data.changelog', 'Changelog awal')
        ->assertJsonPath('data.effective_date', '2026-06-01');

    expect($version->refresh()->content)->toContain('<p>Baru</p>')->not->toContain('<script');

    // Rejected masih editable.
    $this->postJson("/api/v1/versions/{$version->id}/submit")->assertOk();
    Sanctum::actingAs($qa);
    $this->postJson("/api/v1/versions/{$version->id}/reject", ['rejection_note' => 'Kurang lengkap'])->assertOk();

    Sanctum::actingAs($author);
    $this->patchJson("/api/v1/versions/{$version->id}", ['changelog' => 'Diperbaiki'])->assertOk();

    // In review → tidak boleh diubah.
    $this->postJson("/api/v1/versions/{$version->id}/submit")->assertOk();
    $this->patchJson("/api/v1/versions/{$version->id}", ['changelog' => 'Lagi'])
        ->assertStatus(409);

    // Viewer tidak boleh mengubah.
    Sanctum::actingAs(makeUser('viewer'));
    $this->patchJson("/api/v1/versions/{$version->id}", ['changelog' => 'Lagi'])->assertForbidden();
});

it('deletes only draft versions and clears files', function () {
    Storage::fake('sops');
    $author = makeUser('author');
    $qa = makeUser('qa');
    Sanctum::actingAs($author);

    ['sop' => $sop, 'version' => $draft] = workflowSop();
    $this->deleteJson("/api/v1/versions/{$draft->id}")->assertNoContent();
    expect(SopVersion::find($draft->id))->toBeNull();

    // Versi in_review tidak boleh dihapus.
    ['version' => $second] = workflowSop();
    $this->postJson("/api/v1/versions/{$second->id}/submit")->assertOk();

    $this->deleteJson("/api/v1/versions/{$second->id}")->assertStatus(409);

    Sanctum::actingAs($qa);
    $this->deleteJson("/api/v1/versions/{$second->id}")->assertStatus(409);

    Sanctum::actingAs(makeUser('viewer'));
    $this->deleteJson("/api/v1/versions/{$second->id}")->assertForbidden();
});

it('archives a published version and clears the SOP current version', function () {
    $author = makeUser('author');
    $qa = makeUser('qa');
    Sanctum::actingAs($author);

    ['sop' => $sop, 'version' => $version] = workflowSop();
    publishVersion($version, $author, $qa);

    Sanctum::actingAs($qa);
    $this->postJson("/api/v1/versions/{$version->id}/archive")
        ->assertOk()
        ->assertJsonPath('data.approval_status', 'archived');

    expect($sop->refresh()->current_version_id)->toBeNull();
    expect($version->refresh()->approval_status)->toBe(SopVersionStatus::Archived);

    Sanctum::actingAs(makeUser('viewer'));
    $this->getJson('/api/v1/sops')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/sops/{$sop->id}")->assertForbidden();
});
