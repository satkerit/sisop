<?php

namespace App\Notifications;

class SopRejectedNotification extends SopNotification
{
    public function __construct(
        int $sopId,
        int $versionId,
        string $sopCode,
        string $versionNumber,
        string $sopTitle,
        public string $actorName,
        public string $rejectionNote,
    ) {
        parent::__construct($sopId, $versionId, $sopCode, $versionNumber, $sopTitle);
    }

    protected function type(): string
    {
        return 'sop_rejected';
    }

    protected function title(): string
    {
        return 'SOP ditolak';
    }

    public function message(): string
    {
        return "{$this->actorName} menolak {$this->sopCode} versi {$this->versionNumber}.";
    }

    protected function extraData(): array
    {
        return [
            'rejection_note' => $this->rejectionNote,
        ];
    }
}
