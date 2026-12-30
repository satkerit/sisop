<?php

namespace App\Notifications;

class ReviewDueReminderNotification extends SopNotification
{
    public function __construct(
        int $sopId,
        int $versionId,
        string $sopCode,
        string $versionNumber,
        string $sopTitle,
        public int $daysUntilDue,
        public string $reviewDueDate,
    ) {
        parent::__construct($sopId, $versionId, $sopCode, $versionNumber, $sopTitle);
    }

    protected function type(): string
    {
        return 'review_due_reminder';
    }

    protected function title(): string
    {
        return 'Pengingat review SOP';
    }

    public function message(): string
    {
        return "{$this->sopCode} versi {$this->versionNumber} perlu ditinjau dalam {$this->daysUntilDue} hari (jadwal {$this->reviewDueDate}).";
    }

    protected function extraData(): array
    {
        return [
            'days_until_due' => $this->daysUntilDue,
            'review_due_date' => $this->reviewDueDate,
        ];
    }
}
