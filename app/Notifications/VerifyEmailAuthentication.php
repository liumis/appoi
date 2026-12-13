<?php

namespace App\Notifications;

use Filament\Facades\Filament;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerifyEmailAuthentication extends Notification
{
    public function __construct(
        public string $code,
        public int $codeExpiryMinutes,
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
            ->subject('Prisijungimo kodas')
            ->view([
                'html' => 'mail.two-factor',
                'text' => 'mail.two-factor-text',
            ], [
                'code' => $this->code,
                'minutes' => $this->codeExpiryMinutes,
                'loginUrl' => Filament::getLoginUrl(),
            ]);
    }
}
