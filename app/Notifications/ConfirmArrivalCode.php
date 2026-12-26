<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ConfirmArrivalCode extends Notification
{
    public function __construct(
        public string $code,
        public int $codeExpiryMinutes,
        public string $doctorName,
        public string $requesterName,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Atvykimo patvirtinimo kodas')
            ->view([
                'html' => 'mail.arrival-code',
                'text' => 'mail.arrival-code-text',
            ], [
                'code' => $this->code,
                'minutes' => $this->codeExpiryMinutes,
                'doctorName' => $this->doctorName,
                'requesterName' => $this->requesterName,
            ]);
    }
}
