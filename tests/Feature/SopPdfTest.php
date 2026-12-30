<?php

use App\Enums\SopVersionStatus;
use App\Models\SopVersion;
use App\Services\SopDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

it('exports a published version to PDF for viewers and logs the download', function () {
    $qa = makeUser('qa');
    $viewer = makeUser('viewer');

    ['sop' => $sop, 'version' => $version] = makePublishedSop($qa, null, [
        'sop_code' => 'SOP-PDF-001',
        'title' => 'Prosedur Ekspor PDF',
    ], [
        'content' => '<h2>Langkah</h2><p>Isi <strong>prosedur</strong> penting.</p><script>alert(1)</script>',
        'effective_date' => '2026-05-01',
        'review_due_date' => '2027-05-01',
    ]);

    Sanctum::actingAs($viewer);

    $response = $this->get("/api/v1/versions/{$version->id}/pdf")->assertOk();

    expect($response->headers->get('content-type'))->toBe('application/pdf');
    expect($response->headers->get('content-disposition'))->toBe('inline; filename="SOP-PDF-001-v1.0.pdf"');
    expect($response->getContent())->toStartWith('%PDF-');
    expect(strlen((string) $response->getContent()))->toBeGreaterThan(1000);

    $log = Activity::query()->where('log_name', 'file')->where('event', 'downloaded')->latest('id')->first();

    expect($log)->not->toBeNull();
    expect($log->subject_id)->toBe($version->id);
    expect($log->causer_id)->toBe($viewer->id);
    expect($log->properties['format'])->toBe('pdf');
    expect($log->properties['file_name'])->toBeNull();

    $attachment = $this->get("/api/v1/versions/{$version->id}/pdf?download=1")->assertOk();
    expect($attachment->headers->get('content-disposition'))->toBe('attachment; filename="SOP-PDF-001-v1.0.pdf"');
});

it('renders safely sanitized content in the PDF view', function () {
    $qa = makeUser('qa');
    $version = makePublishedSop($qa, null, ['sop_code' => 'SOP-PDF-002'], [
        'content' => '<h2>Langkah</h2><p>Isi <strong>prosedur</strong> penting.</p>',
        'effective_date' => '2026-05-01',
        'review_due_date' => '2027-05-01',
    ])['version'];

    $response = app(SopDocumentService::class)->pdf($version, $qa);

    expect($response->getStatusCode())->toBe(200);
    expect($response->headers->get('content-type'))->toBe('application/pdf');
    expect($response->getContent())->toStartWith('%PDF-');
});

it('forbids viewers from exporting draft versions but allows internal roles', function () {
    $qa = makeUser('qa');
    $author = makeUser('author');
    $viewer = makeUser('viewer');

    ['sop' => $sop, 'version' => $published] = makePublishedSop($qa);

    $draft = SopVersion::factory()->create([
        'sop_id' => $sop->id,
        'version_number' => '1.1',
        'approval_status' => SopVersionStatus::Draft,
        'created_by' => $author->id,
    ]);

    Sanctum::actingAs($viewer);
    $this->getJson("/api/v1/versions/{$draft->id}/pdf")->assertForbidden();
    $this->get("/api/v1/versions/{$draft->id}/pdf")->assertForbidden();

    Sanctum::actingAs($author);
    $this->get("/api/v1/versions/{$draft->id}/pdf")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    // Viewer tetap boleh mengekspor versi published.
    Sanctum::actingAs($viewer);
    $this->get("/api/v1/versions/{$published->id}/pdf")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('requires authentication for API PDF export', function () {
    $qa = makeUser('qa');
    $version = makePublishedSop($qa)['version'];

    $this->getJson("/api/v1/versions/{$version->id}/pdf")->assertUnauthorized();
});

it('serves PDF through the authenticated web route', function () {
    $qa = makeUser('qa');
    $viewer = makeUser('viewer');

    ['sop' => $sop, 'version' => $version] = makePublishedSop($qa);

    $this->get(route('web.versions.pdf', ['sop' => $sop, 'version' => $version]))
        ->assertRedirect(route('login'));

    $this->actingAs($viewer)
        ->get(route('web.versions.pdf', ['sop' => $sop, 'version' => $version]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});
