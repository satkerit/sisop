<?php

namespace App\Notifications;

class SopSubmittedNotification extends SopNotification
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
        return 'sop_submitted';
    }

    protected function title(): string
    {
        return 'SOP menunggu review';
    }

    public function message(): string
    {
        return "{$this->actorName} mengajukan {$this->sopCode} versi {$this->versionNumber} untuk review.";
    }
}
