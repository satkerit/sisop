<?php

use App\Enums\SopVersionStatus;
use App\Models\Department;
use App\Models\Sop;
use App\Models\SopVersion;
use App\Models\User;
use App\Notifications\SopApprovedNotification;
use App\Notifications\SopPublishedNotification;
use App\Notifications\SopRejectedNotification;
use App\Notifications\SopSubmittedNotification;
use App\Services\VersioningService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

uses(DatabaseTruncation::class);

afterEach(function (): void {
    $this->truncateTablesForAllConnections();
});

function notificationVersion(User $creator, array $sopAttributes = [], array $versionAttributes = []): SopVersion
{
    $department = $sopAttributes['department_id'] ?? Department::factory()->create()->id;

    $sop = Sop::factory()->create([
        'created_by' => $creator->id,
        'department_id' => $department,
        ...$sopAttributes,
    ]);

    return SopVersion::factory()->create([
        'sop_id' => $sop->id,
        'version_number' => '1.0',
        'approval_status' => SopVersionStatus::Draft,
        'created_by' => $creator->id,
        'content' => '<p>Konten pengujian notifikasi.</p>',
        ...$versionAttributes,
    ]);
}

it('notifies active approvers when a version is submitted, excluding actor and inactive users', function () {
    Notification::fake();

    $author = makeUser('author');
    $qa = makeUser('qa');
    $inactiveQa = makeUser('qa', ['is_active' => false]);
    $superAdmin = makeUser('super-admin');
    $viewer = makeUser('viewer');

    $version = notificationVersion($author);
    $sop = $version->sop;

    app(VersioningService::class)->submit($version, $author);

    Notification::assertSentTo([$qa, $superAdmin], SopSubmittedNotification::class);
    Notification::assertNotSentTo([$inactiveQa, $viewer, $author], SopSubmittedNotification::class);
    Notification::assertSentTimes(SopSubmittedNotification::class, 2);

    $notification = Notification::sent($qa, SopSubmittedNotification::class)->first();

    expect($notification)->toBeInstanceOf(ShouldQueue::class);
    expect(class_uses_recursive($notification))->toContain(Queueable::class);
    expect($notification->via($qa))->toBe(['database', 'mail']);
    expect($notification->toArray($qa))
        ->type->toBe('sop_submitted')
        ->sop_id->toBe($sop->id)
        ->version_id->toBe($version->id)
        ->sop_code->toBe($sop->sop_code)
        ->version_number->toBe('1.0')
        ->url->toBe('/sops/'.$sop->id);
    expect($notification->toMail($qa)->subject)->toBe('SOP menunggu review - '.$sop->sop_code);
});

it('notifies the version creator when a version is approved', function () {
    Notification::fake();

    $author = makeUser('author');
    $qa = makeUser('qa');

    $version = notificationVersion($author, [], [
        'approval_status' => SopVersionStatus::InReview,
    ]);

    app(VersioningService::class)->approve($version, $qa);

    Notification::assertSentTo($author, SopApprovedNotification::class, function (SopApprovedNotification $notification) use ($author, $version, $qa): bool {
        $data = $notification->toArray($author);

        return $data['type'] === 'sop_approved'
            && $data['version_id'] === $version->id
            && $data['message'] === $qa->name.' menyetujui '.$version->sop->sop_code.' versi 1.0.';
    });
    Notification::assertNotSentTo($qa, SopApprovedNotification::class);
    Notification::assertSentTimes(SopApprovedNotification::class, 1);
});

it('notifies the version creator with rejection note when a version is rejected', function () {
    Notification::fake();

    $author = makeUser('author');
    $qa = makeUser('qa');

    $version = notificationVersion($author, [], [
        'approval_status' => SopVersionStatus::InReview,
    ]);

    app(VersioningService::class)->reject($version, $qa, 'Langkah 3 belum lengkap.');

    Notification::assertSentTo($author, SopRejectedNotification::class, function (SopRejectedNotification $notification) use ($author, $qa): bool {
        $data = $notification->toArray($author);

        return $data['type'] === 'sop_rejected'
            && $data['rejection_note'] === 'Langkah 3 belum lengkap.'
            && $data['message'] === $qa->name.' menolak '.$notification->sopCode.' versi 1.0.';
    });
    Notification::assertNotSentTo($qa, SopRejectedNotification::class);
});

it('does not notify an inactive creator on approve or reject', function () {
    Notification::fake();

    $inactiveAuthor = makeUser('author', ['is_active' => false]);
    $qa = makeUser('qa');

    $version = notificationVersion($inactiveAuthor, [], [
        'approval_status' => SopVersionStatus::InReview,
    ]);

    app(VersioningService::class)->approve($version, $qa);

    Notification::assertNothingSent();
});

it('notifies active users in the SOP department when a version is published', function () {
    Notification::fake();

    $department = Department::factory()->create();
    $otherDepartment = Department::factory()->create();

    $author = makeUser('author', ['department_id' => $otherDepartment->id]);
    $qa = makeUser('qa', ['department_id' => $department->id]);
    $colleague = makeUser('viewer', ['department_id' => $department->id]);
    $inactiveColleague = makeUser('viewer', ['department_id' => $department->id, 'is_active' => false]);
    $outsider = makeUser('viewer', ['department_id' => $otherDepartment->id]);

    $version = notificationVersion($author, ['department_id' => $department->id], [
        'approval_status' => SopVersionStatus::Approved,
        'version_number' => '1.0',
        'effective_date' => '2026-07-01',
    ]);

    app(VersioningService::class)->publish($version, $qa);

    Notification::assertSentTo($colleague, SopPublishedNotification::class, function (SopPublishedNotification $notification) use ($colleague, $version): bool {
        $data = $notification->toArray($colleague);

        return $data['type'] === 'sop_published'
            && $data['version_id'] === $version->id
            && $data['effective_date'] === '2026-07-01'
            && str_contains($data['message'], 'mulai 2026-07-01');
    });

    Notification::assertNotSentTo([$qa, $inactiveColleague, $outsider], SopPublishedNotification::class);
    Notification::assertSentTimes(SopPublishedNotification::class, 1);
});

it('lists, filters, marks read, and marks all notifications through the API', function () {
    $user = makeUser('viewer');
    $other = makeUser('viewer');

    $user->notify(new SopApprovedNotification(1, 10, 'SOP-A', '1.0', 'Judul A', 'QA Satu'));
    $user->notify(new SopApprovedNotification(2, 20, 'SOP-B', '1.1', 'Judul B', 'QA Dua'));

    Sanctum::actingAs($user);

    $list = $this->getJson('/api/v1/notifications')->assertOk();
    $list->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.data.type', 'sop_approved')
        ->assertJsonStructure([
            'success',
            'message',
            'data' => [['id', 'type', 'data' => ['type', 'title', 'message', 'url'], 'read_at', 'created_at']],
            'meta' => ['current_page', 'per_page', 'total', 'last_page'],
        ]);

    $firstId = $list->json('data.0.id');

    $this->getJson('/api/v1/notifications?unread=1')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);

    $this->postJson("/api/v1/notifications/{$firstId}/read")
        ->assertOk()
        ->assertJsonPath('data.id', $firstId)
        ->assertJsonPath('success', true);

    expect($user->notifications()->whereKey($firstId)->first()->read_at)->not->toBeNull();

    $this->getJson('/api/v1/notifications?unread=1')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);

    $this->postJson('/api/v1/notifications/read-all')->assertOk();

    expect($user->unreadNotifications()->count())->toBe(0);

    // Notifikasi milik pengguna lain tidak boleh dibaca.
    $other->notify(new SopApprovedNotification(3, 30, 'SOP-C', '1.0', 'Judul C', 'QA Tiga'));

    $this->postJson('/api/v1/notifications/'.$other->notifications()->first()->id.'/read')
        ->assertNotFound()
        ->assertJsonPath('success', false);

    $this->postJson('/api/v1/notifications/tidak-ada/read')->assertNotFound();

    expect($other->unreadNotifications()->count())->toBe(1);
});
