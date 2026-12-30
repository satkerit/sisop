<?php

use App\Models\Department;
use App\Models\Sop;
use App\Models\SopCategory;
use App\Models\SopVersion;
use App\Services\VersioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('sops');
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function sopFilePayload(array $overrides = []): array
{
    static $sequence = 0;
    $sequence++;

    return [
        'sop_code' => 'SOP-FILE-'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT),
        'title' => 'SOP Berkas '.$sequence,
        'category_id' => SopCategory::factory()->create()->id,
        'department_id' => Department::factory()->create()->id,
        'requires_acknowledgement' => false,
        'content' => '<p>Konten pendukung.</p>',
        ...$overrides,
    ];
}

it('uploads a pdf file to the private sops disk on create', function () {
    $author = makeUser('author');
    Sanctum::actingAs($author);

    $file = UploadedFile::fake()->create('prosedur-backup.pdf', 120, 'application/pdf');

    $response = $this->postJson('/api/v1/sops', sopFilePayload(['file' => $file]))
        ->assertCreated()
        ->assertJsonPath('data.versions.0.has_file', true)
        ->assertJsonPath('data.versions.0.file_name', 'prosedur-backup.pdf');

    $version = SopVersion::findOrFail($response->json('data.versions.0.id'));

    expect($version->file_path)->toMatch('#^'.$version->sop_id.'/'.$version->id.'/[A-Z0-9]+\.pdf$#i');
    Storage::disk('sops')->assertExists($version->file_path);
    Storage::disk('public')->assertMissing($version->file_path);

    $this->assertDatabaseHas('activity_log', [
        'log_name' => 'file',
        'event' => 'file_uploaded',
        'subject_id' => $version->id,
    ]);
});

it('accepts docx uploads', function () {
    Sanctum::actingAs(makeUser('author'));
    $file = UploadedFile::fake()->create('prosedur.docx', 200, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

    $response = $this->postJson('/api/v1/sops', sopFilePayload(['file' => $file]))
        ->assertCreated()
        ->assertJsonPath('data.versions.0.has_file', true);

    $version = SopVersion::findOrFail($response->json('data.versions.0.id'));
    expect($version->file_path)->toEndWith('.docx');
    Storage::disk('sops')->assertExists($version->file_path);
});

it('rejects unsupported file types and oversized files', function () {
    Sanctum::actingAs(makeUser('author'));

    $txt = UploadedFile::fake()->create('catatan.txt', 10, 'text/plain');
    $this->postJson('/api/v1/sops', sopFilePayload(['file' => $txt]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['file']);

    $tooBig = UploadedFile::fake()->create('besar.pdf', 20481, 'application/pdf');
    $this->postJson('/api/v1/sops', sopFilePayload(['file' => $tooBig]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['file']);

    expect(Sop::count())->toBe(0);
});

it('downloads a file for internal roles and logs the download', function () {
    $author = makeUser('author');
    Sanctum::actingAs($author);

    $file = UploadedFile::fake()->create('panduan.pdf', 80, 'application/pdf');
    $sopId = $this->postJson('/api/v1/sops', sopFilePayload(['file' => $file]))->json('data.id');
    $version = Sop::findOrFail($sopId)->versions()->firstOrFail();

    $this->get("/api/v1/versions/{$version->id}/download")
        ->assertOk()
        ->assertDownload('panduan.pdf');

    $this->assertDatabaseHas('activity_log', [
        'log_name' => 'file',
        'event' => 'downloaded',
        'subject_id' => $version->id,
    ]);
});

it('returns inline disposition when preview is requested', function () {
    Sanctum::actingAs(makeUser('author'));
    $file = UploadedFile::fake()->create('pratinjau.pdf', 50, 'application/pdf');
    $sopId = $this->postJson('/api/v1/sops', sopFilePayload(['file' => $file]))->json('data.id');
    $version = Sop::findOrFail($sopId)->versions()->firstOrFail();

    $response = $this->get("/api/v1/versions/{$version->id}/download?preview=1")->assertOk();

    expect($response->headers->get('content-disposition'))->toStartWith('inline');
});

it('returns 404 when the version has no file', function () {
    Sanctum::actingAs(makeUser('author'));
    $sopId = $this->postJson('/api/v1/sops', sopFilePayload())->json('data.id');
    $version = Sop::findOrFail($sopId)->versions()->firstOrFail();

    $this->getJson("/api/v1/versions/{$version->id}/download")
        ->assertNotFound()
        ->assertJsonPath('success', false);
});

it('hides draft files and versions from viewers until published', function () {
    $qa = makeUser('qa');
    Sanctum::actingAs($qa);

    $file = UploadedFile::fake()->create('rahasia.pdf', 60, 'application/pdf');
    $sopId = $this->postJson('/api/v1/sops', sopFilePayload(['file' => $file]))->json('data.id');
    $sop = Sop::findOrFail($sopId);
    $version = $sop->versions()->firstOrFail();

    $viewer = makeUser('viewer');
    Sanctum::actingAs($viewer);

    $this->getJson("/api/v1/versions/{$version->id}")->assertForbidden();
    $this->get("/api/v1/versions/{$version->id}/download")->assertForbidden();
    $this->get("/api/v1/versions/{$version->id}/pdf")->assertForbidden();

    // Terbitkan versi lalu viewer boleh mengunduh.
    $versions = app(VersioningService::class);
    $versions->submit($version, $qa);
    $versions->approve($version->refresh(), $qa);
    $versions->publish($version->refresh(), $qa, '2026-02-01');

    Sanctum::actingAs($viewer);
    $this->getJson("/api/v1/versions/{$version->id}")->assertOk();
    $this->get("/api/v1/versions/{$version->id}/download")->assertOk()->assertDownload('rahasia.pdf');
});

it('replaces and removes a draft file', function () {
    $author = makeUser('author');
    Sanctum::actingAs($author);

    $first = UploadedFile::fake()->create('awal.pdf', 40, 'application/pdf');
    $sopId = $this->postJson('/api/v1/sops', sopFilePayload(['file' => $first]))->json('data.id');
    $version = Sop::findOrFail($sopId)->versions()->firstOrFail();
    $oldPath = $version->file_path;

    $second = UploadedFile::fake()->create('revisi.docx', 45, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

    $this->patch("/api/v1/versions/{$version->id}", ['file' => $second], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.file_name', 'revisi.docx');

    $version->refresh();
    Storage::disk('sops')->assertMissing($oldPath);
    Storage::disk('sops')->assertExists($version->file_path);
    expect($version->file_path)->toEndWith('.docx');

    $newPath = $version->file_path;
    $this->patchJson("/api/v1/versions/{$version->id}", ['remove_file' => true])
        ->assertOk()
        ->assertJsonPath('data.has_file', false)
        ->assertJsonPath('data.file_name', null);

    Storage::disk('sops')->assertMissing($newPath);
    expect($version->refresh()->file_path)->toBeNull();
});

it('deletes physical file when deleting a draft version', function () {
    Sanctum::actingAs(makeUser('author'));
    $file = UploadedFile::fake()->create('hapus.pdf', 30, 'application/pdf');
    $sopId = $this->postJson('/api/v1/sops', sopFilePayload(['file' => $file]))->json('data.id');
    $version = Sop::findOrFail($sopId)->versions()->firstOrFail();
    $path = $version->file_path;

    $this->deleteJson("/api/v1/versions/{$version->id}")->assertNoContent();

    Storage::disk('sops')->assertMissing($path);
    $this->assertDatabaseMissing('sop_versions', ['id' => $version->id]);
});

it('serves files through a temporary signed url without login', function () {
    Sanctum::actingAs(makeUser('author'));
    $file = UploadedFile::fake()->create('signed.pdf', 25, 'application/pdf');
    $sopId = $this->postJson('/api/v1/sops', sopFilePayload(['file' => $file]))->json('data.id');
    $version = Sop::findOrFail($sopId)->versions()->firstOrFail();

    $url = URL::temporarySignedRoute('storage.sops', now()->addMinutes(5), ['version' => $version->id]);

    $this->get($url)->assertOk()->assertDownload('signed.pdf');

    $this->get($url.'tampered')->assertForbidden();
});

it('rejects expired signed urls', function () {
    Sanctum::actingAs(makeUser('author'));
    $file = UploadedFile::fake()->create('expired.pdf', 25, 'application/pdf');
    $sopId = $this->postJson('/api/v1/sops', sopFilePayload(['file' => $file]))->json('data.id');
    $version = Sop::findOrFail($sopId)->versions()->firstOrFail();

    $url = URL::temporarySignedRoute('storage.sops', now()->addMinutes(5), ['version' => $version->id]);

    $this->travel(10)->minutes();

    $this->get($url)->assertForbidden();
});

it('requires authentication for web download routes', function () {
    $version = makePublishedSop(makeUser('qa'))['version'];
    $sop = $version->sop;

    $this->get(route('web.versions.download', ['sop' => $sop, 'version' => $version]))
        ->assertRedirect(route('login'));
});
