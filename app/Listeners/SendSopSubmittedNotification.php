<?php

namespace App\Listeners;

use App\Events\SopSubmitted;
use App\Models\User;
use App\Notifications\SopSubmittedNotification;
use Illuminate\Support\Facades\Notification;

class SendSopSubmittedNotification
{
    public function handle(SopSubmitted $event): void
    {
        $version = $event->version->loadMissing(['sop', 'creator']);
        $sop = $version->sop;

        if ($sop === null) {
            return;
        }

        $recipients = User::permission('versions.approve')
            ->where('users.is_active', true)
            ->where('users.id', '!=', $event->actor->id)
            ->get();

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send($recipients, new SopSubmittedNotification(
            $sop->id,
            $version->id,
            $sop->sop_code,
            $version->version_number,
            $sop->title,
            $event->actor->name,
        ));
    }
}
