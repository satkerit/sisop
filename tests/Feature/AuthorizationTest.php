<?php

use App\Enums\SopVersionStatus;
use App\Models\Department;
use App\Models\Sop;
use App\Models\SopCategory;
use App\Models\SopVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->qa = makeUser('qa');
    $this->author = makeUser('author');
    $this->viewer = makeUser('viewer');
    $this->superAdmin = makeUser('super-admin');

    $this->category = SopCategory::factory()->create(['name' => 'Kategori Matriks']);
    $this->department = Department::factory()->create(['name' => 'Departemen Matriks', 'code' => 'MTX']);

    ['sop' => $this->publishedSop, 'version' => $this->publishedVersion] = makePublishedSop(
        $this->qa,
        $this->department,
        ['category_id' => $this->category->id],
    );

    $this->draftSop = Sop::factory()->create([
        'created_by' => $this->author->id,
        'category_id' => $this->category->id,
        'department_id' => $this->department->id,
    ]);

    $this->draftVersion = SopVersion::factory()->create([
        'sop_id' => $this->draftSop->id,
        'version_number' => '1.0',
        'approval_status' => SopVersionStatus::Draft,
        'created_by' => $this->author->id,
    ]);
});

function authSopPayload(array $overrides = []): array
{
    static $sequence = 0;
    $sequence++;

    return [
        'sop_code' => 'AUTH-SOP-'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT),
        'title' => 'SOP Matriks '.$sequence,
        'category_id' => test()->category->id,
        'department_id' => test()->department->id,
        'requires_acknowledgement' => false,
        'content' => '<p>Konten matriks otorisasi.</p>',
        ...$overrides,
    ];
}

it('rejects unauthenticated requests with a JSON 401 envelope', function () {
    $getPaths = [
        '/api/v1/auth/me',
        '/api/v1/categories',
        '/api/v1/departments',
        '/api/v1/sops',
        '/api/v1/sops/'.$this->publishedSop->id,
        '/api/v1/sops/'.$this->publishedSop->id.'/versions',
        '/api/v1/versions/'.$this->publishedVersion->id,
        '/api/v1/versions/'.$this->publishedVersion->id.'/pdf',
        '/api/v1/sops/'.$this->publishedSop->id.'/acknowledgements',
        '/api/v1/me/pending-acknowledgements',
        '/api/v1/users',
        '/api/v1/roles',
        '/api/v1/permissions',
        '/api/v1/activity-logs',
        '/api/v1/notifications',
    ];

    foreach ($getPaths as $path) {
        $this->getJson($path)->assertUnauthorized()->assertJsonPath('success', false);
    }

    $mutations = [
        ['POST', '/api/v1/sops'],
        ['PATCH', '/api/v1/sops/'.$this->publishedSop->id],
        ['DELETE', '/api/v1/sops/'.$this->publishedSop->id],
        ['POST', '/api/v1/sops/'.$this->publishedSop->id.'/restore'],
        ['POST', '/api/v1/sops/'.$this->publishedSop->id.'/versions'],
        ['PATCH', '/api/v1/versions/'.$this->draftVersion->id],
        ['DELETE', '/api/v1/versions/'.$this->draftVersion->id],
        ['POST', '/api/v1/versions/'.$this->draftVersion->id.'/submit'],
        ['POST', '/api/v1/versions/'.$this->draftVersion->id.'/approve'],
        ['POST', '/api/v1/versions/'.$this->draftVersion->id.'/publish'],
        ['POST', '/api/v1/versions/'.$this->draftVersion->id.'/archive'],
        ['POST', '/api/v1/versions/'.$this->publishedVersion->id.'/acknowledge'],
        ['POST', '/api/v1/categories'],
        ['POST', '/api/v1/departments'],
        ['POST', '/api/v1/users'],
        ['POST', '/api/v1/notifications/read-all'],
    ];

    foreach ($mutations as [$method, $path]) {
        $this->json($method, $path)->assertUnauthorized()->assertJsonPath('success', false);
    }
});

it('enforces viewer permissions and published-only visibility', function () {
    Sanctum::actingAs($this->viewer);

    // Diizinkan.
    $this->getJson('/api/v1/categories')->assertOk();
    $this->getJson('/api/v1/departments')->assertOk();
    $this->getJson('/api/v1/sops')->assertOk();
    $this->getJson('/api/v1/sops/'.$this->publishedSop->id)->assertOk();
    $this->getJson('/api/v1/sops/'.$this->publishedSop->id.'/versions')->assertOk();
    $this->getJson('/api/v1/versions/'.$this->publishedVersion->id)->assertOk();
    $this->get('/api/v1/versions/'.$this->publishedVersion->id.'/pdf')->assertOk();
    $this->getJson('/api/v1/notifications')->assertOk();
    $this->getJson('/api/v1/me/pending-acknowledgements')->assertOk();

    // Draft tidak terlihat dan semua aksi tulis ditolak.
    $this->getJson('/api/v1/sops/'.$this->draftSop->id)->assertForbidden();
    $this->getJson('/api/v1/versions/'.$this->draftVersion->id)->assertForbidden();
    $this->get('/api/v1/versions/'.$this->draftVersion->id.'/pdf')->assertForbidden();

    $this->postJson('/api/v1/sops', authSopPayload())->assertForbidden()->assertJsonPath('success', false);
    $this->patchJson('/api/v1/sops/'.$this->publishedSop->id, ['title' => 'Ubah'])->assertForbidden();
    $this->deleteJson('/api/v1/sops/'.$this->publishedSop->id)->assertForbidden();
    $this->postJson('/api/v1/sops/'.$this->publishedSop->id.'/versions')->assertForbidden();
    $this->patchJson('/api/v1/versions/'.$this->draftVersion->id, ['changelog' => 'Ubah'])->assertForbidden();
    $this->deleteJson('/api/v1/versions/'.$this->draftVersion->id)->assertForbidden();
    $this->postJson('/api/v1/versions/'.$this->draftVersion->id.'/submit')->assertForbidden();
    $this->postJson('/api/v1/versions/'.$this->draftVersion->id.'/approve')->assertForbidden();
    $this->postJson('/api/v1/versions/'.$this->draftVersion->id.'/reject', ['rejection_note' => 'x'])->assertForbidden();
    $this->postJson('/api/v1/versions/'.$this->draftVersion->id.'/publish', ['effective_date' => '2026-08-01'])->assertForbidden();
    $this->postJson('/api/v1/versions/'.$this->publishedVersion->id.'/archive')->assertForbidden();

    $this->postJson('/api/v1/categories', ['name' => 'Baru'])->assertForbidden();
    $this->putJson('/api/v1/categories/'.$this->category->id, ['name' => 'Ubah'])->assertForbidden();
    $this->deleteJson('/api/v1/categories/'.$this->category->id)->assertForbidden();
    $this->postJson('/api/v1/departments', ['name' => 'Baru', 'code' => 'NEW'])->assertForbidden();
    $this->putJson('/api/v1/departments/'.$this->department->id, ['name' => 'Ubah'])->assertForbidden();
    $this->deleteJson('/api/v1/departments/'.$this->department->id)->assertForbidden();
    $this->getJson('/api/v1/users')->assertForbidden();
    $this->getJson('/api/v1/roles')->assertForbidden();
    $this->getJson('/api/v1/permissions')->assertForbidden();
    $this->getJson('/api/v1/activity-logs')->assertForbidden();
    $this->getJson('/api/v1/sops/'.$this->publishedSop->id.'/acknowledgements')->assertForbidden();
});

it('enforces author permissions and workflow restrictions', function () {
    Sanctum::actingAs($this->author);

    // Diizinkan: membuat SOP, mengubah metadata SOP, membuat/mengubah/menghapus draf, submit.
    $created = $this->postJson('/api/v1/sops', authSopPayload())->assertCreated();
    $createdId = $created->json('data.id');

    $this->getJson('/api/v1/sops/'.$this->draftSop->id)->assertOk();
    $this->patchJson('/api/v1/sops/'.$this->draftSop->id, ['title' => 'Judul Author'])->assertOk();

    $newVersion = $this->postJson('/api/v1/sops/'.$this->publishedSop->id.'/versions', ['bump' => 'minor'])
        ->assertCreated();
    $newVersionId = $newVersion->json('data.id');

    $this->patchJson('/api/v1/versions/'.$newVersionId, [
        'content' => '<p>Konten author.</p>',
        'changelog' => 'Perubahan author.',
    ])->assertOk();

    $this->postJson('/api/v1/versions/'.$newVersionId.'/submit')->assertOk();

    $deletable = SopVersion::factory()->create([
        'sop_id' => $this->publishedSop->id,
        'version_number' => '1.9',
        'approval_status' => SopVersionStatus::Draft,
        'created_by' => $this->author->id,
    ]);
    $this->deleteJson('/api/v1/versions/'.$deletable->id)->assertNoContent();

    // Ditolak: approve/reject/publish/archive, hapus/restore SOP, kategori, departemen, user, audit, laporan ack.
    $inReview = SopVersion::factory()->create([
        'sop_id' => $this->draftSop->id,
        'version_number' => '2.0',
        'approval_status' => SopVersionStatus::InReview,
        'created_by' => $this->author->id,
    ]);

    $this->postJson('/api/v1/versions/'.$inReview->id.'/approve')->assertForbidden();
    $this->postJson('/api/v1/versions/'.$inReview->id.'/reject', ['rejection_note' => 'x'])->assertForbidden();
    $this->postJson('/api/v1/versions/'.$inReview->id.'/publish', ['effective_date' => '2026-08-01'])->assertForbidden();
    $this->postJson('/api/v1/versions/'.$inReview->id.'/archive')->assertForbidden();

    $this->deleteJson('/api/v1/sops/'.$createdId)->assertForbidden();

    $trashed = Sop::factory()->create([
        'created_by' => $this->author->id,
        'category_id' => $this->category->id,
        'department_id' => $this->department->id,
    ]);
    $trashed->delete();
    $this->postJson('/api/v1/sops/'.$trashed->id.'/restore')->assertForbidden();

    $this->postJson('/api/v1/categories', ['name' => 'Kategori Author'])->assertForbidden();
    $this->putJson('/api/v1/categories/'.$this->category->id, ['name' => 'Ubah'])->assertForbidden();
    $this->deleteJson('/api/v1/categories/'.$this->category->id)->assertForbidden();
    $this->postJson('/api/v1/departments', ['name' => 'Dept Author', 'code' => 'AUT'])->assertForbidden();
    $this->putJson('/api/v1/departments/'.$this->department->id, ['name' => 'Ubah'])->assertForbidden();
    $this->deleteJson('/api/v1/departments/'.$this->department->id)->assertForbidden();
    $this->getJson('/api/v1/users')->assertForbidden();
    $this->getJson('/api/v1/roles')->assertForbidden();
    $this->getJson('/api/v1/activity-logs')->assertForbidden();
    $this->getJson('/api/v1/sops/'.$this->publishedSop->id.'/acknowledgements')->assertForbidden();
});

it('enforces qa permissions across workflow, categories, and audit', function () {
    Sanctum::actingAs($this->qa);

    // Kategori dan audit diizinkan; hapus kategori bukan milik QA.
    $cat = $this->postJson('/api/v1/categories', ['name' => 'Kategori QA'])->assertCreated();
    $this->putJson('/api/v1/categories/'.$cat->json('data.id'), ['name' => 'Kategori QA Diubah'])->assertOk();
    $this->deleteJson('/api/v1/categories/'.$cat->json('data.id'))->assertForbidden();

    $this->getJson('/api/v1/activity-logs')->assertOk();
    $this->getJson('/api/v1/sops/'.$this->publishedSop->id.'/acknowledgements')->assertOk();

    // Workflow diizinkan untuk QA.
    $toApprove = SopVersion::factory()->create([
        'sop_id' => $this->publishedSop->id,
        'version_number' => '1.1',
        'approval_status' => SopVersionStatus::InReview,
        'created_by' => $this->author->id,
    ]);
    $this->postJson('/api/v1/versions/'.$toApprove->id.'/approve')->assertOk();
    $this->postJson('/api/v1/versions/'.$toApprove->id.'/publish', ['effective_date' => '2026-08-01'])->assertOk();
    $this->postJson('/api/v1/versions/'.$toApprove->id.'/archive')->assertOk();

    $toReject = SopVersion::factory()->create([
        'sop_id' => $this->draftSop->id,
        'version_number' => '1.1',
        'approval_status' => SopVersionStatus::InReview,
        'created_by' => $this->author->id,
    ]);
    $this->postJson('/api/v1/versions/'.$toReject->id.'/reject', ['rejection_note' => 'Perbaiki.'])->assertOk();

    // Hapus SOP boleh untuk QA.
    $deletableSop = Sop::factory()->create([
        'created_by' => $this->qa->id,
        'category_id' => $this->category->id,
        'department_id' => $this->department->id,
    ]);
    $this->deleteJson('/api/v1/sops/'.$deletableSop->id)->assertNoContent();

    // Restore SOP hanya Super Admin.
    $this->postJson('/api/v1/sops/'.$deletableSop->id.'/restore')->assertForbidden();

    // Departemen, pengguna, role tetap ditolak.
    $this->postJson('/api/v1/departments', ['name' => 'Dept QA', 'code' => 'QAA'])->assertForbidden();
    $this->putJson('/api/v1/departments/'.$this->department->id, ['name' => 'Ubah'])->assertForbidden();
    $this->deleteJson('/api/v1/departments/'.$this->department->id)->assertForbidden();
    $this->getJson('/api/v1/users')->assertForbidden();
    $this->postJson('/api/v1/users', [
        'name' => 'User QA',
        'email' => 'user.qa@sisop.local',
        'password' => 'password123',
    ])->assertForbidden();
    $this->getJson('/api/v1/roles')->assertForbidden();
    $this->getJson('/api/v1/permissions')->assertForbidden();
});

it('allows super-admin to manage categories, departments, users, and restore SOPs', function () {
    Sanctum::actingAs($this->superAdmin);

    $cat = $this->postJson('/api/v1/categories', ['name' => 'Kategori Super'])->assertCreated();
    $this->putJson('/api/v1/categories/'.$cat->json('data.id'), ['name' => 'Kategori Super 2'])->assertOk();
    $this->deleteJson('/api/v1/categories/'.$cat->json('data.id'))->assertNoContent();

    $dept = $this->postJson('/api/v1/departments', ['name' => 'Departemen Super', 'code' => 'SUP'])->assertCreated();
    $this->putJson('/api/v1/departments/'.$dept->json('data.id'), ['name' => 'Departemen Super 2', 'code' => 'SU2'])->assertOk();
    $this->deleteJson('/api/v1/departments/'.$dept->json('data.id'))->assertNoContent();

    $user = $this->postJson('/api/v1/users', [
        'name' => 'Pengguna Super',
        'email' => 'pengguna.super@sisop.local',
        'password' => 'password123',
        'roles' => ['viewer'],
    ])->assertCreated();
    $this->putJson('/api/v1/users/'.$user->json('data.id'), ['name' => 'Pengguna Super 2'])->assertOk();
    $this->deleteJson('/api/v1/users/'.$user->json('data.id'))->assertNoContent();

    $this->getJson('/api/v1/users')->assertOk();
    $this->getJson('/api/v1/roles')->assertOk();
    $this->getJson('/api/v1/permissions')->assertOk();
    $this->getJson('/api/v1/activity-logs')->assertOk();
    $this->getJson('/api/v1/sops/'.$this->publishedSop->id.'/acknowledgements')->assertOk();

    $this->publishedSop->delete();
    $this->postJson('/api/v1/sops/'.$this->publishedSop->id.'/restore')
        ->assertOk()
        ->assertJsonPath('data.id', $this->publishedSop->id);
});

it('hides soft-deleted SOPs and denies version access until restored', function () {
    $this->publishedSop->delete();

    Sanctum::actingAs($this->qa);

    $this->getJson('/api/v1/sops/'.$this->publishedSop->id)->assertNotFound()->assertJsonPath('success', false);
    $this->getJson('/api/v1/sops/'.$this->publishedSop->id.'/versions')->assertNotFound();
    $this->getJson('/api/v1/versions/'.$this->publishedVersion->id)->assertForbidden();
    $this->get('/api/v1/versions/'.$this->publishedVersion->id.'/pdf')->assertForbidden();

    Sanctum::actingAs($this->viewer);
    $this->getJson('/api/v1/versions/'.$this->publishedVersion->id)->assertForbidden();

    Sanctum::actingAs($this->superAdmin);
    $this->postJson('/api/v1/sops/'.$this->publishedSop->id.'/restore')
        ->assertOk()
        ->assertJsonPath('data.id', $this->publishedSop->id);

    Sanctum::actingAs($this->viewer);
    $this->getJson('/api/v1/sops/'.$this->publishedSop->id)->assertOk();
    $this->getJson('/api/v1/versions/'.$this->publishedVersion->id)->assertOk();
});

it('returns a JSON 404 envelope for unknown API resources and routes', function () {
    Sanctum::actingAs($this->qa);

    $this->getJson('/api/v1/sops/999999')->assertNotFound()->assertJsonPath('success', false);
    $this->getJson('/api/v1/sops/999999/versions')->assertNotFound();
    $this->getJson('/api/v1/versions/999999')->assertNotFound();
    $this->getJson('/api/v1/versions/999999/pdf')->assertNotFound();
    $this->deleteJson('/api/v1/versions/999999')->assertNotFound();
    $this->patchJson('/api/v1/sops/999999', ['title' => 'Tidak Ada'])->assertNotFound();
    $this->getJson('/api/v1/tidak-ada')->assertNotFound()->assertJsonPath('success', false);
});
