<?php

use App\Enums\SopVersionStatus;
use App\Livewire\AcknowledgementReport;
use App\Livewire\ActivityLogList;
use App\Livewire\CategoryManager;
use App\Livewire\Dashboard;
use App\Livewire\DepartmentManager;
use App\Livewire\NotificationCenter;
use App\Livewire\PendingAcknowledgements;
use App\Livewire\SopForm;
use App\Livewire\SopIndex;
use App\Livewire\SopShow;
use App\Livewire\UserManager;
use App\Models\Department;
use App\Models\Sop;
use App\Models\SopAcknowledgement;
use App\Models\SopCategory;
use App\Models\SopVersion;
use App\Models\User;
use App\Notifications\SopApprovedNotification;
use App\Services\AcknowledgementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('manages categories through the livewire category manager', function () {
    $qa = makeUser('qa');

    $this->actingAs($qa);

    Livewire::test(CategoryManager::class)
        ->set('name', 'Keselamatan Kerja')
        ->set('description', 'Kategori K3')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('feedback', 'Kategori berhasil dibuat.');

    $category = SopCategory::where('name', 'Keselamatan Kerja')->firstOrFail();
    expect($category->slug)->toBe('keselamatan-kerja');

    Livewire::test(CategoryManager::class)
        ->set('name', 'Keselamatan Kerja')
        ->call('save')
        ->assertHasNoErrors();

    expect(SopCategory::where('name', 'Keselamatan Kerja')->count())->toBe(2);

    Livewire::test(CategoryManager::class)
        ->call('edit', $category->id)
        ->assertSet('name', 'Keselamatan Kerja')
        ->set('name', 'Keselamatan dan Kesehatan Kerja')
        ->set('slug', '')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('feedback', 'Kategori berhasil diperbarui.');

    expect($category->refresh()->name)->toBe('Keselamatan dan Kesehatan Kerja');
    expect($category->slug)->toBe('keselamatan-dan-kesehatan-kerja');

    $child = SopCategory::factory()->create([
        'parent_id' => $category->id,
        'name' => 'Sub K3',
    ]);

    $admin = makeUser('super-admin');
    $this->actingAs($admin);

    // Kategori dengan sub-kategori tidak dapat dihapus.
    Livewire::test(CategoryManager::class)
        ->call('delete', $category->id)
        ->assertSet('errorMessage', 'Kategori masih memiliki sub-kategori dan tidak dapat dihapus.');

    expect(SopCategory::find($category->id))->not->toBeNull();

    // Kategori yang masih dipakai SOP tidak dapat dihapus.
    $sop = Sop::factory()->create([
        'category_id' => $child->id,
        'created_by' => $admin->id,
        'department_id' => Department::factory()->create()->id,
    ]);

    Livewire::test(CategoryManager::class)
        ->call('delete', $child->id)
        ->assertSet('errorMessage', 'Kategori masih digunakan oleh SOP dan tidak dapat dihapus.');

    $sop->forceDelete();

    Livewire::test(CategoryManager::class)
        ->call('delete', $child->id)
        ->assertSet('feedback', 'Kategori berhasil dihapus.');

    expect(SopCategory::find($child->id))->toBeNull();
});

it('manages departments through the livewire department manager', function () {
    $admin = makeUser('super-admin');

    $this->actingAs($admin);

    Livewire::test(DepartmentManager::class)
        ->set('name', 'Quality Assurance')
        ->set('code', ' qa ')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('feedback', 'Departemen berhasil dibuat.');

    $department = Department::where('name', 'Quality Assurance')->firstOrFail();
    expect($department->code)->toBe('QA');

    Livewire::test(DepartmentManager::class)
        ->set('name', 'Quality Assurance')
        ->set('code', 'Q2')
        ->call('save')
        ->assertHasErrors(['name']);

    Livewire::test(DepartmentManager::class)
        ->set('name', 'Invalid Code')
        ->set('code', 'bad code!')
        ->call('save')
        ->assertHasErrors(['code']);

    Livewire::test(DepartmentManager::class)
        ->call('edit', $department->id)
        ->assertSet('name', 'Quality Assurance')
        ->set('name', 'Quality Control')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('feedback', 'Departemen berhasil diperbarui.');

    expect($department->refresh()->name)->toBe('Quality Control');

    // Departemen yang masih memiliki pengguna tidak dapat dihapus.
    $user = makeUser('viewer', ['department_id' => $department->id]);

    Livewire::test(DepartmentManager::class)
        ->call('delete', $department->id)
        ->assertSet('errorMessage', 'Departemen masih digunakan oleh pengguna dan tidak dapat dihapus.');

    $user->forceDelete();

    Livewire::test(DepartmentManager::class)
        ->call('delete', $department->id)
        ->assertSet('feedback', 'Departemen berhasil dihapus.');

    expect(Department::find($department->id))->toBeNull();
    $this->assertDatabaseHas('activity_log', [
        'log_name' => 'department',
        'event' => 'deleted',
    ]);
});

it('manages users through the livewire user manager with self-protection and history guard', function () {
    $admin = makeUser('super-admin', ['name' => 'Admin Livewire', 'email' => 'admin.lw@sisop.local']);
    $department = Department::factory()->create();

    $this->actingAs($admin);

    Livewire::test(UserManager::class)
        ->set('name', 'Pengguna Livewire')
        ->set('email', 'pengguna.lw@sisop.local')
        ->set('password', 'password123')
        ->set('department_id', (string) $department->id)
        ->set('roles', ['qa'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('feedback', 'Pengguna berhasil dibuat.');

    $created = User::where('email', 'pengguna.lw@sisop.local')->firstOrFail();
    expect($created->hasRole('qa'))->toBeTrue();
    expect($created->department_id)->toBe($department->id);

    Livewire::test(UserManager::class)
        ->call('edit', $created->id)
        ->assertSet('name', 'Pengguna Livewire')
        ->assertSet('roles', ['qa'])
        ->set('name', 'Pengguna Livewire Diubah')
        ->set('roles', ['author'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('feedback', 'Pengguna berhasil diperbarui.');

    $created->refresh();
    expect($created->name)->toBe('Pengguna Livewire Diubah');
    expect($created->hasRole('author'))->toBeTrue();
    expect($created->hasRole('qa'))->toBeFalse();

    // Admin tidak dapat menonaktifkan, menurunkan role, atau menghapus dirinya sendiri.
    Livewire::test(UserManager::class)
        ->call('edit', $admin->id)
        ->set('is_active', false)
        ->call('save')
        ->assertSet('errorMessage', 'Anda tidak dapat menonaktifkan akun sendiri.');

    Livewire::test(UserManager::class)
        ->call('edit', $admin->id)
        ->set('roles', [])
        ->call('save')
        ->assertSet('errorMessage', 'Anda tidak dapat mencabut role super-admin dari akun sendiri.');

    Livewire::test(UserManager::class)
        ->call('delete', $admin->id)
        ->assertSet('errorMessage', 'Anda tidak dapat menghapus akun sendiri.');

    // Pengguna dengan riwayat tidak dapat dihapus.
    $author = makeUser('author');
    Sop::factory()->create(['created_by' => $author->id]);

    Livewire::test(UserManager::class)
        ->call('delete', $author->id)
        ->assertSet('errorMessage', 'Pengguna memiliki riwayat transaksi dan tidak dapat dihapus. Nonaktifkan melalui status aktif.');

    // Pengguna tanpa riwayat dapat dihapus.
    $fresh = makeUser('viewer', ['email' => 'fresh.lw@sisop.local']);

    Livewire::test(UserManager::class)
        ->call('delete', $fresh->id)
        ->assertSet('feedback', 'Pengguna berhasil dihapus.');

    expect(User::find($fresh->id))->toBeNull();

    // Filter pencarian dan role.
    Livewire::test(UserManager::class)
        ->set('search', 'admin.lw')
        ->assertSee('Admin Livewire')
        ->assertDontSee('Pengguna Livewire Diubah');
});

it('renders the SOP index with filters through livewire', function () {
    $qa = makeUser('qa');
    $viewer = makeUser('viewer');

    ['sop' => $alpha] = makePublishedSop($qa, null, ['sop_code' => 'SOP-ALPHA', 'title' => 'Alpha']);
    ['sop' => $beta] = makePublishedSop($qa, null, ['sop_code' => 'SOP-BETA', 'title' => 'Beta']);

    $this->actingAs($viewer);

    Livewire::test(SopIndex::class)
        ->assertSee('SOP-ALPHA')
        ->assertSee('SOP-BETA')
        ->set('search', 'ALPHA')
        ->assertSee('SOP-ALPHA')
        ->assertDontSee('SOP-BETA')
        ->set('search', 'tidak-ada')
        ->assertDontSee('SOP-ALPHA')
        ->call('resetFilters')
        ->assertSet('search', '')
        ->assertSee('SOP-BETA');
});

it('creates and updates SOP metadata through the livewire form', function () {
    $author = makeUser('author');
    $category = SopCategory::factory()->create();
    $department = Department::factory()->create();

    $this->actingAs($author);

    Livewire::test(SopForm::class)
        ->set('sop_code', ' sop-lw-001 ')
        ->set('title', 'SOP Livewire Baru')
        ->set('category_id', (string) $category->id)
        ->set('department_id', (string) $department->id)
        ->set('content', '<p>Konten <strong>baru</strong>.</p><script>alert(1)</script>')
        ->set('effective_date', '2026-08-01')
        ->call('save')
        ->assertHasNoErrors();

    $sop = Sop::where('sop_code', 'SOP-LW-001')->firstOrFail();
    expect($sop->title)->toBe('SOP Livewire Baru');
    expect($sop->currentVersion)->toBeNull();
    expect($sop->versions()->count())->toBe(1);

    $version = $sop->versions()->first();
    expect($version->approval_status)->toBe(SopVersionStatus::Draft);
    expect($version->content)->not->toContain('<script');

    Livewire::test(SopForm::class)
        ->set('sop_code', 'SOP-LW-001')
        ->set('title', '')
        ->call('save')
        ->assertHasErrors(['sop_code', 'title', 'category_id', 'department_id']);

    Livewire::test(SopForm::class, ['sop' => $sop])
        ->assertSet('title', 'SOP Livewire Baru')
        ->set('title', 'Judul Diperbarui')
        ->call('save')
        ->assertHasNoErrors();

    expect($sop->refresh()->title)->toBe('Judul Diperbarui');
});

it('runs the SOP version workflow through livewire actions', function () {
    $qa = makeUser('qa');
    $author = makeUser('author');
    $category = SopCategory::factory()->create();
    $department = Department::factory()->create();

    $sop = Sop::factory()->create([
        'created_by' => $author->id,
        'category_id' => $category->id,
        'department_id' => $department->id,
    ]);
    $v1 = SopVersion::factory()->create([
        'sop_id' => $sop->id,
        'version_number' => '1.0',
        'approval_status' => SopVersionStatus::Draft,
        'created_by' => $author->id,
        'content' => '<p>Konten awal.</p>',
    ]);

    $this->actingAs($author);

    Livewire::test(SopShow::class, ['sop' => $sop])
        ->call('startEdit', $v1->id)
        ->assertSet('editingVersionId', $v1->id)
        ->set('content', '<p>Konten draf <em>diperbarui</em>.</p>')
        ->set('changelog', 'Revisi awal.')
        ->call('saveVersion')
        ->assertHasNoErrors()
        ->assertSet('feedback', 'Draf versi 1.0 berhasil disimpan.');

    expect($v1->refresh()->content)->toContain('<em>diperbarui</em>')
        ->and($v1->changelog)->toBe('Revisi awal.');

    Livewire::test(SopShow::class, ['sop' => $sop])
        ->call('submit', $v1->id)
        ->assertSet('feedback', 'Versi 1.0 berhasil diajukan untuk review.');

    expect($v1->refresh()->approval_status)->toBe(SopVersionStatus::InReview);

    $this->actingAs($qa);

    Livewire::test(SopShow::class, ['sop' => $sop])
        ->call('approve', $v1->id)
        ->assertSet('feedback', 'Versi 1.0 berhasil disetujui.');

    expect($v1->refresh()->approval_status)->toBe(SopVersionStatus::Approved);

    Livewire::test(SopShow::class, ['sop' => $sop])
        ->call('startPublish', $v1->id)
        ->assertSet('publishingVersionId', $v1->id)
        ->set('publish_effective_date', '2026-09-01')
        ->call('publish')
        ->assertHasNoErrors()
        ->assertSet('feedback', 'Versi 1.0 berhasil diterbitkan.');

    $sop->refresh();
    $v1->refresh();
    expect($v1->approval_status)->toBe(SopVersionStatus::Published)
        ->and($sop->current_version_id)->toBe($v1->id)
        ->and($v1->effective_date->toDateString())->toBe('2026-09-01');

    Livewire::test(SopShow::class, ['sop' => $sop])
        ->call('createVersion', 'minor')
        ->assertHasNoErrors()
        ->assertSet('feedback', 'Draf versi 1.1 berhasil dibuat.')
        ->set('content', '<p>Konten versi 1.1.</p>')
        ->set('changelog', 'Pembaruan minor.')
        ->call('saveVersion')
        ->assertHasNoErrors()
        ->assertSet('feedback', 'Draf versi 1.1 berhasil disimpan.');

    $v2 = SopVersion::where('sop_id', $sop->id)->where('version_number', '1.1')->firstOrFail();
    expect($v2->approval_status)->toBe(SopVersionStatus::Draft);

    Livewire::test(SopShow::class, ['sop' => $sop])
        ->call('submit', $v2->id)
        ->assertSet('feedback', 'Versi 1.1 berhasil diajukan untuk review.');

    Livewire::test(SopShow::class, ['sop' => $sop])
        ->call('startReject', $v2->id)
        ->call('reject')
        ->assertHasErrors(['rejection_note']);

    Livewire::test(SopShow::class, ['sop' => $sop])
        ->call('startReject', $v2->id)
        ->set('rejection_note', 'Perlu perbaikan langkah.')
        ->call('reject')
        ->assertHasNoErrors()
        ->assertSet('feedback', 'Versi 1.1 ditolak.');

    expect($v2->refresh()->approval_status)->toBe(SopVersionStatus::Rejected);

    // Versi yang sudah ditolak bukan Draft sehingga tidak dapat dihapus.
    Livewire::test(SopShow::class, ['sop' => $sop])
        ->call('deleteVersion', $v2->id)
        ->assertSet('errorMessage', 'Hanya versi berstatus Draft yang dapat dihapus.');

    expect(SopVersion::find($v2->id))->not->toBeNull();

    // Draf murni dapat dihapus.
    $draft = SopVersion::factory()->create([
        'sop_id' => $sop->id,
        'version_number' => '1.9',
        'approval_status' => SopVersionStatus::Draft,
        'created_by' => $qa->id,
    ]);

    Livewire::test(SopShow::class, ['sop' => $sop])
        ->call('deleteVersion', $draft->id)
        ->assertSet('feedback', 'Draf versi 1.9 berhasil dihapus.');

    expect(SopVersion::find($draft->id))->toBeNull();

    Livewire::test(SopShow::class, ['sop' => $sop])
        ->call('archive', $v1->id)
        ->assertSet('feedback', 'Versi 1.0 berhasil diarsipkan.');

    expect($v1->refresh()->approval_status)->toBe(SopVersionStatus::Archived);
});

it('acknowledges SOPs through the dashboard, pending list, and detail page', function () {
    $qa = makeUser('qa');
    $viewer = makeUser('viewer');

    ['sop' => $sop, 'version' => $version] = makePublishedSop($qa, null, [
        'sop_code' => 'SOP-ACK-LW',
        'requires_acknowledgement' => true,
    ]);

    $this->actingAs($viewer);

    Livewire::test(Dashboard::class)
        ->assertSee('SOP-ACK-LW')
        ->call('acknowledge', $sop->id)
        ->assertSet('feedback', 'Konfirmasi baca berhasil dicatat.');

    expect(SopAcknowledgement::where('sop_version_id', $version->id)->where('user_id', $viewer->id)->exists())->toBeTrue();

    Livewire::test(Dashboard::class)
        ->call('acknowledge', $sop->id)
        ->assertSet('feedback', 'SOP ini sudah Anda konfirmasi sebelumnya.');

    $secondViewer = makeUser('viewer');
    $this->actingAs($secondViewer);

    Livewire::test(PendingAcknowledgements::class)
        ->assertSee('SOP-ACK-LW')
        ->call('acknowledge', $sop->id)
        ->assertSet('feedback', 'Konfirmasi baca berhasil dicatat. Terima kasih.');

    expect(SopAcknowledgement::where('sop_version_id', $version->id)->where('user_id', $secondViewer->id)->exists())->toBeTrue();

    $thirdViewer = makeUser('viewer');
    $this->actingAs($thirdViewer);

    Livewire::test(SopShow::class, ['sop' => $sop])
        ->call('acknowledge')
        ->assertSet('feedback', 'Konfirmasi baca berhasil dicatat. Terima kasih.');

    expect(SopAcknowledgement::where('sop_version_id', $version->id)->where('user_id', $thirdViewer->id)->exists())->toBeTrue();
});

it('marks notifications read through the notification center', function () {
    $user = makeUser('viewer');

    $user->notify(new SopApprovedNotification(1, 10, 'SOP-N1', '1.0', 'Judul N1', 'QA'));
    $user->notify(new SopApprovedNotification(2, 20, 'SOP-N2', '1.0', 'Judul N2', 'QA'));

    $this->actingAs($user);

    $firstId = $user->notifications()->first()->id;

    Livewire::test(NotificationCenter::class)
        ->assertSee('SOP-N1')
        ->set('unreadOnly', true)
        ->call('markRead', $firstId)
        ->assertSet('feedback', 'Notifikasi ditandai sudah dibaca.');

    expect($user->notifications()->whereKey($firstId)->first()->read_at)->not->toBeNull();

    Livewire::test(NotificationCenter::class)
        ->call('markAllRead')
        ->assertSet('feedback', 'Semua notifikasi ditandai sudah dibaca.');

    expect($user->unreadNotifications()->count())->toBe(0);
});

it('filters activity logs and renders acknowledgement reports through livewire', function () {
    $qa = makeUser('qa');
    $viewer = makeUser('viewer');

    activity('sop')->causedBy($qa)->event('created')->log('Membuat SOP Livewire');
    activity('version')->causedBy($qa)->event('submitted')->log('Mengajukan versi Livewire');

    ['sop' => $sop, 'version' => $version] = makePublishedSop($qa, null, [
        'sop_code' => 'SOP-REPORT-LW',
        'requires_acknowledgement' => true,
    ]);

    $this->actingAs($viewer);
    app(AcknowledgementService::class)->acknowledge($version, $viewer);

    $this->actingAs($qa);

    Livewire::test(ActivityLogList::class)
        ->assertSee('Membuat SOP Livewire')
        ->assertSee('Mengajukan versi Livewire')
        ->set('logName', 'sop')
        ->assertSee('Membuat SOP Livewire')
        ->assertDontSee('Mengajukan versi Livewire')
        ->set('logName', 'version')
        ->set('search', 'Livewire')
        ->assertSee('Mengajukan versi Livewire');

    Livewire::test(AcknowledgementReport::class, ['sop' => $sop->id])
        ->assertSee('SOP-REPORT-LW')
        ->set('sopId', (string) $sop->id)
        ->assertSee('1.0')
        ->assertSee($viewer->name);

    Livewire::test(AcknowledgementReport::class)
        ->set('sopId', '999999')
        ->assertSee('SOP tidak ditemukan.');
});
