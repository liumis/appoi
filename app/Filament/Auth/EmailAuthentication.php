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
    public function verifyCode(#[SensitiveParameter] string $code, ?HasEmailAuthentication $user = null): bool
    {
        $subject = $user ?? Filament::auth()->user();
        $accepted = parent::verifyCode($code, $user);

        if ($subject instanceof User && ! Filament::auth()->check()) {
            ActivityLogger::record(
                action: Log::ACTION_LOGIN_2FA,
                success: $accepted,
                username: filled($subject->email) ? (string) $subject->email : null,
                userId: $subject->getAuthIdentifier(),
            );
        }

        return $accepted;
    }
}
