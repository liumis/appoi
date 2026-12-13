<?php

namespace App\Filament\Auth;

use App\Models\BlockedIp;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Notifications\Notification;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use LogicException;
use SensitiveParameter;

class RequestPasswordReset extends BaseRequestPasswordReset
{
    public function request(): void
    {
        if (BlockedIp::contains(request()->ip())) {
            Notification::make()
                ->title('Šis IP adresas užblokuotas.')
                ->danger()
                ->send();

            return;
        }

        try {
            $this->rateLimit(10, 300);
        } catch (TooManyRequestsException) {
            Notification::make()
                ->title('Per daug priminimų iš šio IP adreso. Bandykite po 5 min.')
                ->danger()
                ->send();

            return;
        }

        $data = $this->form->getState();
        $emailKey = 'password-reset:'.sha1(Str::lower(trim((string) ($data['email'] ?? ''))));

        if (RateLimiter::tooManyAttempts($emailKey, 1)) {
            Notification::make()
                ->title('Šiam el. paštui priminimą galima siųsti kartą per 5 min.')
                ->danger()
                ->send();

            return;
        }

        RateLimiter::hit($emailKey, 300);

        $status = Password::broker(Filament::getAuthPasswordBroker())->sendResetLink(
            $this->getCredentialsFromFormData($data),
            function (CanResetPassword $user, #[SensitiveParameter] string $token): void {
                if (
                    ($user instanceof FilamentUser) &&
                    (! $user->canAccessPanel(Filament::getCurrentOrDefaultPanel()))
                ) {
                    return;
                }

                if (! method_exists($user, 'notify')) {
                    $userClass = $user::class;

                    throw new LogicException("Model [{$userClass}] does not have a [notify()] method.");
                }

                $notification = app(ResetPasswordNotification::class, ['token' => $token]);
                $notification->url = Filament::getResetPasswordUrl($token, $user);

                // Siunčiama iškart: Cloud aplinkoje eilės darbuotojo nėra.
                $user->notifyNow($notification);

                if (class_exists(PasswordResetLinkSent::class)) {
                    event(new PasswordResetLinkSent($user));
                }
            },
        );

        if ($status !== Password::RESET_LINK_SENT) {
            $this->getFailureNotification($status)?->send();

            return;
        }

        $this->getSentNotification($status)?->send();

        $this->form->fill();
    }
}
