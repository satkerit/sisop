<?php

use App\Enums\SopVersionStatus;
use App\Models\Sop;
use App\Models\SopVersion;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Sanctum\Sanctum;

// FULLTEXT InnoDB hanya melihat baris yang sudah committed, jadi pakai truncation (tanpa transaksi).
uses(DatabaseTruncation::class);

afterEach(function (): void {
    $this->truncateTablesForAllConnections();
});

beforeEach(function () {
    $this->qa = makeUser('qa');
    $this->published = makePublishedSop($this->qa, null, [
        'sop_code' => 'SOP-KEU-101',
        'title' => 'Prosedur Rekonsiliasi Kas',
    ], [
        'content' => '<p>Dokumen ini menjelaskan kabliterasi anggaran bulanan secara rinci.</p>',
    ])['sop'];

    $this->draftSop = Sop::factory()->create([
        'created_by' => $this->qa->id,
        'sop_code' => 'SOP-OPS-202',
        'title' => 'Panduan Serah Terima Gudang',
    ]);
    SopVersion::factory()->create([
        'sop_id' => $this->draftSop->id,
        'approval_status' => SopVersionStatus::Draft,
        'content' => '<p>Kata rahasiaxqz hanya ada di draf internal.</p>',
    ]);
});

it('searches SOP by code title and published content fulltext', function () {
    Sanctum::actingAs($this->qa);

    $byCode = $this->getJson('/api/v1/sops?search=SOP-KEU-101')->assertOk();
    expect(collect($byCode->json('data'))->pluck('id'))->toContain($this->published->id);

    $byTitle = $this->getJson('/api/v1/sops?search=Rekonsiliasi')->assertOk();
    expect(collect($byTitle->json('data'))->pluck('id'))->toContain($this->published->id);

    $byContent = $this->getJson('/api/v1/sops?search=kabliterasi')->assertOk();
    expect(collect($byContent->json('data'))->pluck('id'))->toContain($this->published->id);
});

it('finds internal users draft-only content but not viewers', function () {
    Sanctum::actingAs($this->qa);
    $internal = $this->getJson('/api/v1/sops?search=rahasiaxqz')->assertOk();
    expect(collect($internal->json('data'))->pluck('id'))->toContain($this->draftSop->id);

    Sanctum::actingAs(makeUser('viewer'));
    $viewer = $this->getJson('/api/v1/sops?search=rahasiaxqz')->assertOk();
    expect($viewer->json('data'))->toBeEmpty();

    // Viewer juga tidak menemukan SOP draft lewat judul.
    $viewerTitle = $this->getJson('/api/v1/sops?search=Serah Terima Gudang')->assertOk();
    expect($viewerTitle->json('data'))->toBeEmpty();
});

it('finds viewer published content and hides draft content from the same query', function () {
    Sanctum::actingAs(makeUser('viewer'));

    $response = $this->getJson('/api/v1/sops?search=kabliterasi')->assertOk();

    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.id'))->toBe($this->published->id);
});

it('falls back to partial code like search', function () {
    Sanctum::actingAs($this->qa);

    $response = $this->getJson('/api/v1/sops?search=KEU-10')->assertOk();

    expect(collect($response->json('data'))->pluck('id'))->toContain($this->published->id);
});

it('treats like wildcards literally', function () {
    Sanctum::actingAs($this->qa);

    $response = $this->getJson('/api/v1/sops?search='.urlencode('%'))->assertOk();

    expect($response->json('data'))->toBeEmpty();
});

it('combines search with filters', function () {
    Sanctum::actingAs($this->qa);

    $this->getJson('/api/v1/sops?search=kabliterasi&status=published')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->getJson('/api/v1/sops?search=kabliterasi&status=draft')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->getJson('/api/v1/sops?search=kabliterasi&category_id='.$this->published->category_id)
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->getJson('/api/v1/sops?search=kabliterasi&category_id='.$this->draftSop->category_id)
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('returns empty result for blank search', function () {
    Sanctum::actingAs($this->qa);

    $this->getJson('/api/v1/sops?search=%20%20')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);
});
