<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

abstract class SopNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(
        public int $sopId,
        public int $versionId,
        public string $sopCode,
        public string $versionNumber,
        public string $sopTitle,
    ) {}

    abstract protected function type(): string;

    abstract protected function title(): string;

    abstract public function message(): string;

    /**
     * @return array<string, mixed>
     */
    protected function extraData(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type(),
            'title' => $this->title(),
            'message' => $this->message(),
            'sop_id' => $this->sopId,
            'version_id' => $this->versionId,
            'sop_code' => $this->sopCode,
            'version_number' => $this->versionNumber,
            'sop_title' => $this->sopTitle,
            'url' => '/sops/'.$this->sopId,
            ...$this->extraData(),
        ];
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title().' - '.$this->sopCode)
            ->greeting('Halo, '.($notifiable->name ?? 'Pengguna'))
            ->line($this->message())
            ->action('Lihat SOP', url('/sops/'.$this->sopId));

        foreach ($this->extraData() as $key => $value) {
            if (is_string($value) && $value !== '') {
                $mail->line(ucfirst(str_replace('_', ' ', $key)).': '.$value);
            }
        }

        return $mail->salutation('Sistem Manajemen SOP');
    }
}
