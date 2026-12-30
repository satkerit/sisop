<?php

namespace App\Listeners;

use App\Events\SopRejected;
use App\Models\User;
use App\Notifications\SopRejectedNotification;
use Illuminate\Support\Facades\Notification;

class SendSopRejectedNotification
{
    public function handle(SopRejected $event): void
    {
        $version = $event->version->loadMissing(['sop', 'creator']);
        $sop = $version->sop;

        if ($sop === null) {
            return;
        }

        $creator = User::query()->find($version->created_by);

        if ($creator === null || ! $creator->is_active || $creator->id === $event->actor->id) {
            return;
        }

        Notification::send($creator, new SopRejectedNotification(
            $sop->id,
            $version->id,
            $sop->sop_code,
            $version->version_number,
            $sop->title,
            $event->actor->name,
            $event->rejectionNote,
        ));
    }
}
