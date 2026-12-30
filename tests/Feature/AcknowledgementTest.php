<?php

use App\Enums\SopVersionStatus;
use App\Models\Department;
use App\Models\Sop;
use App\Models\SopAcknowledgement;
use App\Models\SopVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('records an acknowledgement idempotently and logs activity only once', function () {
    $qa = makeUser('qa');
    $viewer = makeUser('viewer');

    ['sop' => $sop, 'version' => $version] = makePublishedSop($qa, null, [
        'requires_acknowledgement' => true,
    ]);

    Sanctum::actingAs($viewer);

    $first = $this->postJson("/api/v1/versions/{$version->id}/acknowledge")
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.sop_version_id', $version->id)
        ->assertJsonPath('data.user_id', $viewer->id);

    expect($first->json('data.acknowledged_at'))->not->toBeNull();

    $second = $this->postJson("/api/v1/versions/{$version->id}/acknowledge")
        ->assertOk()
        ->assertJsonPath('data.id', $first->json('data.id'));

    expect($second->json('message'))->toContain('sudah');

    expect(SopAcknowledgement::where('sop_version_id', $version->id)->where('user_id', $viewer->id)->count())->toBe(1);
    $this->assertDatabaseCount('activity_log', 1);
    $this->assertDatabaseHas('activity_log', [
        'log_name' => 'acknowledgement',
        'event' => 'acknowledged',
        'subject_id' => $version->id,
        'causer_id' => $viewer->id,
    ]);
});

it('rejects acknowledgement for versions that are not the active published version', function () {
    $qa = makeUser('qa');
    $viewer = makeUser('viewer');

    ['sop' => $sop, 'version' => $published] = makePublishedSop($qa);

    $draft = SopVersion::factory()->create([
        'sop_id' => $sop->id,
        'version_number' => '1.1',
        'approval_status' => SopVersionStatus::Draft,
        'created_by' => $qa->id,
    ]);

    $archived = SopVersion::factory()->create([
        'sop_id' => $sop->id,
        'version_number' => '0.9',
        'approval_status' => SopVersionStatus::Archived,
        'created_by' => $qa->id,
    ]);

    Sanctum::actingAs($viewer);

    $this->postJson("/api/v1/versions/{$draft->id}/acknowledge")->assertStatus(409)->assertJsonPath('success', false);
    $this->postJson("/api/v1/versions/{$archived->id}/acknowledge")->assertStatus(409);
    $this->postJson("/api/v1/versions/{$published->id}/acknowledge")->assertCreated();

    // Setelah versi aktif diarsipkan, tidak ada versi yang dapat di-acknowledge.
    $published->update(['approval_status' => SopVersionStatus::Archived]);
    $sop->update(['current_version_id' => null]);

    $this->postJson("/api/v1/versions/{$published->id}/acknowledge")->assertStatus(409);

    expect(SopAcknowledgement::count())->toBe(1);
});

it('requires authentication to acknowledge and view pending acknowledgements', function () {
    $qa = makeUser('qa');
    ['version' => $version] = makePublishedSop($qa);

    $this->postJson("/api/v1/versions/{$version->id}/acknowledge")->assertUnauthorized();
    $this->getJson('/api/v1/me/pending-acknowledgements')->assertUnauthorized();
});

it('lists pending acknowledgement SOPs and requires re-acknowledgement after a new version', function () {
    $qa = makeUser('qa');
    $viewer = makeUser('viewer');

    ['sop' => $pending, 'version' => $pendingVersion] = makePublishedSop($qa, null, [
        'requires_acknowledgement' => true,
    ]);
    ['sop' => $acked, 'version' => $ackedVersion] = makePublishedSop($qa, null, [
        'requires_acknowledgement' => true,
    ]);
    ['sop' => $notRequired] = makePublishedSop($qa, null, [
        'requires_acknowledgement' => false,
    ]);

    $draftSop = Sop::factory()->create(['created_by' => $qa->id, 'requires_acknowledgement' => true]);
    SopVersion::factory()->create([
        'sop_id' => $draftSop->id,
        'approval_status' => SopVersionStatus::Draft,
        'created_by' => $qa->id,
    ]);

    ['sop' => $rolledOver, 'version' => $rolledOverV1] = makePublishedSop($qa, null, [
        'requires_acknowledgement' => true,
    ]);

    Sanctum::actingAs($viewer);

    $this->postJson("/api/v1/versions/{$ackedVersion->id}/acknowledge")->assertCreated();
    $this->postJson("/api/v1/versions/{$rolledOverV1->id}/acknowledge")->assertCreated();

    $response = $this->getJson('/api/v1/me/pending-acknowledgements')->assertOk();

    expect(collect($response->json('data'))->pluck('id')->all())->toBe([$pending->id]);
    expect($response->json('meta.total'))->toBe(1);

    // Versi baru yang terbit membuat SOP kembali wajib di-acknowledge.
    $v2 = SopVersion::factory()->create([
        'sop_id' => $rolledOver->id,
        'version_number' => '1.1',
        'approval_status' => SopVersionStatus::Published,
        'created_by' => $qa->id,
        'approved_by' => $qa->id,
        'approved_at' => now(),
        'published_at' => now(),
    ]);
    $rolledOverV1->update(['approval_status' => SopVersionStatus::Archived]);
    $rolledOver->update(['current_version_id' => $v2->id]);

    $afterPublish = $this->getJson('/api/v1/me/pending-acknowledgements')->assertOk();
    $ids = collect($afterPublish->json('data'))->pluck('id')->all();

    expect($ids)->toContain($pending->id, $rolledOver->id)
        ->not->toContain($acked->id, $notRequired->id, $draftSop->id);

    // Setelah user mengonfirmasi versi baru, SOP hilang dari daftar pending.
    $this->postJson("/api/v1/versions/{$v2->id}/acknowledge")->assertCreated();

    $afterAck = $this->getJson('/api/v1/me/pending-acknowledgements')->assertOk();
    expect(collect($afterAck->json('data'))->pluck('id')->all())->toBe([$pending->id]);
});

it('returns an acknowledgement report with status filters for authorized reviewers', function () {
    $department = Department::factory()->create(['name' => 'Operasional']);
    $qa = makeUser('qa', ['department_id' => $department->id, 'name' => 'QA Reviewer']);
    $alice = makeUser('viewer', ['department_id' => $department->id, 'name' => 'Alice']);
    $bob = makeUser('viewer', ['department_id' => $department->id, 'name' => 'Bob']);
    $inactive = makeUser('viewer', ['department_id' => $department->id, 'name' => 'Inactive', 'is_active' => false]);
    $carla = makeUser('author', ['name' => 'Carla']);

    ['sop' => $sop, 'version' => $version] = makePublishedSop($qa, $department, [
        'requires_acknowledgement' => true,
    ]);

    Sanctum::actingAs($alice);
    $this->postJson("/api/v1/versions/{$version->id}/acknowledge")->assertCreated();

    Sanctum::actingAs($qa);

    $all = $this->getJson("/api/v1/sops/{$sop->id}/acknowledgements")
        ->assertOk()
        ->assertJsonPath('meta.total', 4)
        ->assertJsonStructure([
            'success',
            'message',
            'data' => [['user_id', 'name', 'email', 'department', 'status', 'acknowledged_at']],
            'meta' => ['current_page', 'per_page', 'total', 'last_page'],
        ]);

    $rows = collect($all->json('data'))->keyBy('email');

    expect($rows[$alice->email])->toMatchArray([
        'name' => 'Alice',
        'department' => 'Operasional',
        'status' => 'acknowledged',
    ]);
    expect($rows[$alice->email]['acknowledged_at'])->not->toBeNull();
    expect($rows[$bob->email]['status'])->toBe('pending');
    expect($rows[$bob->email]['acknowledged_at'])->toBeNull();
    expect($rows[$carla->email]['department'])->toBe($carla->department->name);
    expect($rows->has($inactive->email))->toBeFalse();

    $acknowledged = $this->getJson("/api/v1/sops/{$sop->id}/acknowledgements?status=acknowledged")
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
    expect($acknowledged->json('data.0.email'))->toBe($alice->email);

    $pending = $this->getJson("/api/v1/sops/{$sop->id}/acknowledgements?status=pending")
        ->assertOk()
        ->assertJsonPath('meta.total', 3);
    expect(collect($pending->json('data'))->pluck('email')->all())->not->toContain($alice->email);

    $this->getJson("/api/v1/sops/{$sop->id}/acknowledgements?status=invalid")
        ->assertStatus(422)
        ->assertJsonValidationErrors(['status']);
});

it('forbids unauthorized roles from viewing the acknowledgement report', function (string $role) {
    $qa = makeUser('qa');
    ['sop' => $sop] = makePublishedSop($qa);

    Sanctum::actingAs(makeUser($role));

    $this->getJson("/api/v1/sops/{$sop->id}/acknowledgements")->assertForbidden();
})->with(['viewer', 'author']);

it('returns conflict when reporting an SOP without an active published version', function () {
    $qa = makeUser('qa');
    $sop = Sop::factory()->create(['created_by' => $qa->id]);
    SopVersion::factory()->create([
        'sop_id' => $sop->id,
        'approval_status' => SopVersionStatus::Draft,
        'created_by' => $qa->id,
    ]);

    Sanctum::actingAs($qa);

    $this->getJson("/api/v1/sops/{$sop->id}/acknowledgements")
        ->assertStatus(409)
        ->assertJsonPath('success', false);
});
