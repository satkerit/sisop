<?php

use App\Models\Sop;
use App\Models\SopVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->qa = makeUser('qa');
    $this->author = makeUser('author');
    ['sop' => $this->sop, 'version' => $this->version] = makePublishedSop($this->qa);

    $this->logSopCreated = activity('sop')
        ->causedBy($this->qa)
        ->performedOn($this->sop)
        ->event('created')
        ->withProperties(['sop_code' => $this->sop->sop_code])
        ->log('Membuat SOP '.$this->sop->sop_code);

    $this->logVersionSubmitted = activity('version')
        ->causedBy($this->author)
        ->performedOn($this->version)
        ->event('submitted')
        ->withProperties(['version_number' => '1.0'])
        ->log('Mengajukan versi 1.0');

    $this->logCategoryUpdated = activity('category')
        ->event('updated')
        ->log('Memperbarui kategori');

    $this->logSopUpdated = activity('sop')
        ->causedBy($this->author)
        ->performedOn($this->sop)
        ->event('updated')
        ->withProperties(['title' => 'Judul Baru'])
        ->log('Memperbarui SOP '.$this->sop->sop_code);

    DB::table('activity_log')->where('id', $this->logSopCreated->id)->update(['created_at' => '2026-01-10 10:00:00']);
    DB::table('activity_log')->where('id', $this->logVersionSubmitted->id)->update(['created_at' => '2026-01-15 10:00:00']);
    DB::table('activity_log')->where('id', $this->logCategoryUpdated->id)->update(['created_at' => '2026-02-01 10:00:00']);
    DB::table('activity_log')->where('id', $this->logSopUpdated->id)->update(['created_at' => '2026-02-05 10:00:00']);
});

it('allows only roles with activity-log.view permission to access the endpoint', function () {
    $endpoint = '/api/v1/activity-logs';

    Sanctum::actingAs(makeUser('viewer'));
    $this->getJson($endpoint)->assertForbidden()->assertJsonPath('success', false);

    Sanctum::actingAs(makeUser('author'));
    $this->getJson($endpoint)->assertForbidden();

    Sanctum::actingAs(makeUser('qa'));
    $this->getJson($endpoint)->assertOk();

    Sanctum::actingAs(makeUser('super-admin'));
    $this->getJson($endpoint)->assertOk();
});

it('lists activity logs newest first with resource fields', function () {
    Sanctum::actingAs($this->qa);

    $response = $this->getJson('/api/v1/activity-logs')->assertOk();

    $response->assertJsonPath('meta.total', 4)
        ->assertJsonPath('data.0.event', 'updated')
        ->assertJsonPath('data.0.log_name', 'sop')
        ->assertJsonPath('data.0.causer.id', $this->author->id)
        ->assertJsonPath('data.0.properties.title', 'Judul Baru')
        ->assertJsonStructure([
            'success',
            'message',
            'data' => [[
                'id', 'log_name', 'description', 'event',
                'subject_type', 'subject_id', 'causer_type', 'causer_id',
                'causer' => ['id', 'name', 'email'],
                'properties', 'attribute_changes', 'created_at',
            ]],
            'meta' => ['current_page', 'per_page', 'total', 'last_page'],
        ]);

    expect($response->json('data.0.subject_type'))->toBe(Sop::class);
    expect($response->json('data.0.subject_id'))->toBe($this->sop->id);

    // Causer null untuk aksi sistem.
    $systemLog = collect($response->json('data'))->firstWhere('log_name', 'category');
    expect($systemLog['causer'])->toBeNull();
    expect($systemLog['causer_id'])->toBeNull();
});

it('filters activity logs by log name, event, causer, subject, and date range', function () {
    Sanctum::actingAs($this->qa);

    $byLog = $this->getJson('/api/v1/activity-logs?log_name=sop')->assertOk();
    expect($byLog->json('meta.total'))->toBe(2);
    expect(collect($byLog->json('data'))->pluck('log_name')->unique()->all())->toBe(['sop']);

    $byEvent = $this->getJson('/api/v1/activity-logs?event=updated')->assertOk();
    expect($byEvent->json('meta.total'))->toBe(2);

    $byCauser = $this->getJson('/api/v1/activity-logs?causer_id='.$this->qa->id)->assertOk();
    expect($byCauser->json('meta.total'))->toBe(1);
    expect($byCauser->json('data.0.id'))->toBe($this->logSopCreated->id);

    $bySubjectType = $this->getJson('/api/v1/activity-logs?subject_type='.urlencode(SopVersion::class))->assertOk();
    expect($bySubjectType->json('meta.total'))->toBe(1);
    expect($bySubjectType->json('data.0.id'))->toBe($this->logVersionSubmitted->id);

    $bySubject = $this->getJson('/api/v1/activity-logs?subject_type='.urlencode(Sop::class).'&subject_id='.$this->sop->id)->assertOk();
    expect($bySubject->json('meta.total'))->toBe(2);

    $from = $this->getJson('/api/v1/activity-logs?date_from=2026-02-01')->assertOk();
    expect($from->json('meta.total'))->toBe(2);

    $to = $this->getJson('/api/v1/activity-logs?date_to=2026-01-31')->assertOk();
    expect($to->json('meta.total'))->toBe(2);

    $combined = $this->getJson('/api/v1/activity-logs?log_name=sop&causer_id='.$this->author->id.'&date_from=2026-02-01&date_to=2026-02-28')
        ->assertOk();
    expect($combined->json('meta.total'))->toBe(1);
    expect($combined->json('data.0.id'))->toBe($this->logSopUpdated->id);

    $paged = $this->getJson('/api/v1/activity-logs?per_page=2&page=2')->assertOk();
    expect($paged->json('data'))->toHaveCount(2);
    expect($paged->json('meta.current_page'))->toBe(2);
    expect($paged->json('meta.last_page'))->toBe(2);
    expect($paged->json('data.0.id'))->toBe($this->logVersionSubmitted->id);
});

it('rejects invalid activity log filter payloads', function () {
    Sanctum::actingAs($this->qa);

    $this->getJson('/api/v1/activity-logs?date_from=bukan-tanggal')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['date_from']);

    $this->getJson('/api/v1/activity-logs?causer_id=abc')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['causer_id']);
});
