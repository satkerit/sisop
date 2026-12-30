<?php

namespace App\Console\Commands;

use App\Enums\SopVersionStatus;
use App\Models\SopVersion;
use App\Models\User;
use App\Notifications\ReviewDueReminderNotification;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

class ReviewReminderCommand extends Command
{
    protected $signature = 'sop:review-reminders';

    protected $description = 'Kirim pengingat review SOP untuk versi published yang jatuh tempo H-30, H-7, atau H-1';

    public function handle(): int
    {
        $today = now()->startOfDay();
        $targets = [];

        foreach ([30, 7, 1] as $days) {
            $targets[$today->copy()->addDays($days)->toDateString()] = $days;
        }

        $recipients = User::permission('versions.approve')
            ->where('users.is_active', true)
            ->get();

        if ($recipients->isEmpty()) {
            $this->info('Tidak ada penerima pengingat review.');

            return self::SUCCESS;
        }

        $versions = SopVersion::query()
            ->with('sop')
            ->where('approval_status', SopVersionStatus::Published->value)
            ->whereIn('review_due_date', array_keys($targets))
            ->whereHas('sop', fn (Builder $q) => $q->whereColumn('sops.current_version_id', 'sop_versions.id'))
            ->get();

        $sent = 0;

        foreach ($versions as $version) {
            $sop = $version->sop;

            if ($sop === null || $version->review_due_date === null) {
                continue;
            }

            $dueDate = $version->review_due_date->toDateString();
            $days = $targets[$dueDate] ?? null;

            if ($days === null) {
                continue;
            }

            $cacheKey = "sop:review-reminder:{$version->id}:{$days}:{$today->toDateString()}";

            if (Cache::has($cacheKey)) {
                continue;
            }

            Notification::send($recipients, new ReviewDueReminderNotification(
                $sop->id,
                $version->id,
                $sop->sop_code,
                $version->version_number,
                $sop->title,
                $days,
                $dueDate,
            ));

            Cache::put($cacheKey, true, now()->addDay());
            $sent++;
        }

        $this->info("{$sent} pengingat review dikirim.");

        return self::SUCCESS;
    }
}
