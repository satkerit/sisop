<?php

namespace App\Listeners;

use App\Events\SopPublished;
use App\Models\User;
use App\Notifications\SopPublishedNotification;
use Illuminate\Support\Facades\Notification;

class SendSopPublishedNotification
{
    public function handle(SopPublished $event): void
    {
        $version = $event->version->loadMissing(['sop', 'creator']);
        $sop = $version->sop;

        if ($sop === null || $sop->department_id === null) {
            return;
        }

        $recipients = User::query()
            ->where('department_id', $sop->department_id)
            ->where('is_active', true)
            ->where('id', '!=', $event->actor->id)
            ->get();

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send($recipients, new SopPublishedNotification(
            $sop->id,
            $version->id,
            $sop->sop_code,
            $version->version_number,
            $sop->title,
            $version->effective_date?->toDateString(),
        ));
    }
}
