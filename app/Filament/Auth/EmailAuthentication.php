<?php

namespace App\Filament\Auth;

use App\Models\Log;
use App\Models\User;
use App\Services\ActivityLogger;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Auth\MultiFactor\Email\EmailAuthentication as BaseEmailAuthentication;
use Filament\Facades\Filament;
use SensitiveParameter;

class EmailAuthentication extends BaseEmailAuthentication
{
    public function sendCode(HasEmailAuthentication $user): bool
    {
        $sent = parent::sendCode($user);

        if ($user instanceof User && ! Filament::auth()->check()) {
            ActivityLogger::record(
                action: Log::ACTION_LOGIN_2FA,
                success: $sent,
                username: $this->logUsername($user),
                userId: $user->getAuthIdentifier(),
                context: ['type' => 'request'],
            );
        }

        return $sent;
    }

    public function verifyCode(#[SensitiveParameter] string $code, ?HasEmailAuthentication $user = null): bool
    {
        $subject = $user ?? Filament::auth()->user();
        $accepted = parent::verifyCode($code, $user);

        if ($subject instanceof User && ! Filament::auth()->check()) {
            ActivityLogger::record(
                action: Log::ACTION_LOGIN_2FA,
                success: $accepted,
                username: $this->logUsername($subject),
                userId: $subject->getAuthIdentifier(),
                context: [
                    'type' => 'verify',
                    'code' => $code,
                ],
            );
        }

        return $accepted;
    }

    private function logUsername(User $user): ?string
    {
        if (filled($user->username)) {
            return (string) $user->username;
        }

        if (filled($user->email)) {
            return (string) $user->email;
        }

        return null;
    }
}
