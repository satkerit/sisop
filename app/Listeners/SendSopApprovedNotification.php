<?php

namespace App\Listeners;

use App\Events\SopApproved;
use App\Models\User;
use App\Notifications\SopApprovedNotification;
use Illuminate\Support\Facades\Notification;

class SendSopApprovedNotification
{
    public function handle(SopApproved $event): void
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

        Notification::send($creator, new SopApprovedNotification(
            $sop->id,
            $version->id,
            $sop->sop_code,
            $version->version_number,
            $sop->title,
            $event->actor->name,
        ));
    }
}
