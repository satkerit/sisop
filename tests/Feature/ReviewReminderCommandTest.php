<?php

use App\Enums\SopVersionStatus;
use App\Models\SopVersion;
use App\Notifications\ReviewDueReminderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

it('sends review reminders for H-30, H-7, and H-1 published current versions', function () {
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-06-01 08:00:00'));

    $qa1 = makeUser('qa');
    $qa2 = makeUser('super-admin');
    $inactiveQa = makeUser('qa', ['is_active' => false]);
    $viewer = makeUser('viewer');

    $v30 = makePublishedSop($qa1, null, ['sop_code' => 'SOP-H30'], ['review_due_date' => '2026-07-01'])['version'];
    $v7 = makePublishedSop($qa1, null, ['sop_code' => 'SOP-H7'], ['review_due_date' => '2026-06-08'])['version'];
    $v1 = makePublishedSop($qa1, null, ['sop_code' => 'SOP-H1'], ['review_due_date' => '2026-06-02'])['version'];
    makePublishedSop($qa1, null, ['sop_code' => 'SOP-H2'], ['review_due_date' => '2026-06-03']);

    // Versi published yang bukan current_version_id tidak boleh diingatkan.
    ['sop' => $nonCurrentSop, 'version' => $nonCurrentV1] = makePublishedSop($qa1, null, ['sop_code' => 'SOP-OLD'], ['review_due_date' => '2026-07-01']);
    $currentV2 = SopVersion::factory()->create([
        'sop_id' => $nonCurrentSop->id,
        'version_number' => '2.0',
        'approval_status' => SopVersionStatus::Published,
        'review_due_date' => '2027-01-01',
        'created_by' => $qa1->id,
    ]);
    $nonCurrentSop->update(['current_version_id' => $currentV2->id]);

    // Versi archived tidak boleh diingatkan.
    ['sop' => $archivedSop, 'version' => $archived] = makePublishedSop($qa1, null, ['sop_code' => 'SOP-ARCH'], ['review_due_date' => '2026-07-01']);
    $archived->update(['approval_status' => SopVersionStatus::Archived]);
    $archivedSop->update(['current_version_id' => null]);

    $this->artisan('sop:review-reminders')
        ->expectsOutput('3 pengingat review dikirim.')
        ->assertSuccessful();

    Notification::assertSentTo([$qa1, $qa2], ReviewDueReminderNotification::class, function (ReviewDueReminderNotification $notification, array $channels, object $notifiable) use ($v30): bool {
        $data = $notification->toArray($notifiable);

        return $notification->versionId === $v30->id
            && $notification->daysUntilDue === 30
            && $notification->reviewDueDate === '2026-07-01'
            && in_array('database', $channels, true)
            && in_array('mail', $channels, true)
            && $data['type'] === 'review_due_reminder'
            && $data['days_until_due'] === 30;
    });

    Notification::assertSentTo([$qa1, $qa2], ReviewDueReminderNotification::class, fn (ReviewDueReminderNotification $n): bool => $n->versionId === $v7->id && $n->daysUntilDue === 7);
    Notification::assertSentTo([$qa1, $qa2], ReviewDueReminderNotification::class, fn (ReviewDueReminderNotification $n): bool => $n->versionId === $v1->id && $n->daysUntilDue === 1);

    Notification::assertNotSentTo([$inactiveQa, $viewer], ReviewDueReminderNotification::class);
    Notification::assertSentTimes(ReviewDueReminderNotification::class, 6);

    foreach ([$v30, $v7, $v1] as $version) {
        expect(Notification::sent($qa1, ReviewDueReminderNotification::class)->contains(
            fn (ReviewDueReminderNotification $n): bool => $n->versionId === $version->id,
        ))->toBeTrue();
    }

    expect(Notification::sent($qa1, ReviewDueReminderNotification::class)->contains(
        fn (ReviewDueReminderNotification $n): bool => in_array($n->versionId, [$nonCurrentV1->id, $archived->id], true),
    ))->toBeFalse();
});

it('deduplicates reminders on repeated runs on the same day', function () {
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-06-01 08:00:00'));

    $qa = makeUser('qa');
    makePublishedSop($qa, null, ['sop_code' => 'SOP-DEDUP'], ['review_due_date' => '2026-06-08']);

    $this->artisan('sop:review-reminders')
        ->expectsOutput('1 pengingat review dikirim.')
        ->assertSuccessful();

    $this->artisan('sop:review-reminders')
        ->expectsOutput('0 pengingat review dikirim.')
        ->assertSuccessful();

    Notification::assertSentTimes(ReviewDueReminderNotification::class, 1);

    // Hari berikutnya tidak lagi jatuh pada H-30/H-7/H-1 untuk due date ini.
    $this->travelTo(Carbon::parse('2026-06-02 08:00:00'));

    $this->artisan('sop:review-reminders')
        ->expectsOutput('0 pengingat review dikirim.')
        ->assertSuccessful();

    Notification::assertSentTimes(ReviewDueReminderNotification::class, 1);
});

it('skips gracefully when there are no eligible approvers', function () {
    Notification::fake();

    $this->artisan('sop:review-reminders')
        ->expectsOutput('Tidak ada penerima pengingat review.')
        ->assertSuccessful();

    Notification::assertNothingSent();
});
