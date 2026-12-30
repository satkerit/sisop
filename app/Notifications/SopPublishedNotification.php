<?php

namespace App\Notifications;

class SopPublishedNotification extends SopNotification
{
    public function __construct(
        int $sopId,
        int $versionId,
        string $sopCode,
        string $versionNumber,
        string $sopTitle,
        public ?string $effectiveDate = null,
    ) {
        parent::__construct($sopId, $versionId, $sopCode, $versionNumber, $sopTitle);
    }

    protected function type(): string
    {
        return 'sop_published';
    }

    protected function title(): string
    {
        return 'SOP diterbitkan';
    }

    public function message(): string
    {
        $effective = $this->effectiveDate;

        return "{$this->sopCode} versi {$this->versionNumber} telah diterbitkan"
            .($effective !== null ? " dan berlaku mulai {$effective}" : '').'.';
    }

    protected function extraData(): array
    {
        return [
            'effective_date' => $this->effectiveDate,
        ];
    }
}
