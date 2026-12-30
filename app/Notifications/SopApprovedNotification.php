<?php

namespace App\Notifications;

class SopApprovedNotification extends SopNotification
{
    public function __construct(
        int $sopId,
        int $versionId,
        string $sopCode,
        string $versionNumber,
        string $sopTitle,
        public string $actorName,
    ) {
        parent::__construct($sopId, $versionId, $sopCode, $versionNumber, $sopTitle);
    }

    protected function type(): string
    {
        return 'sop_approved';
    }

    protected function title(): string
    {
        return 'SOP disetujui';
    }

    public function message(): string
    {
        return "{$this->actorName} menyetujui {$this->sopCode} versi {$this->versionNumber}.";
    }
}
