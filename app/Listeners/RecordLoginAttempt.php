<?php

namespace App\Listeners;

use App\Models\Log;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\PasswordGuesser;
use App\Support\Impersonation;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Hash;

class RecordLoginAttempt
{
    public function successful(Login $event): void
    {
        if ($event->guard !== 'web' || Impersonation::switching()) {
            return;
        }

        session()->forget('auth.attempted_login');

        if ($event->remember) {
            session(['auth.via_remember' => true]);

            return;
        }

        $user = $event->user;

        session([
            'auth.login_at' => now()->toIso8601String(),
            'auth.via_remember' => false,
            'auth.session_version' => $user instanceof User ? (int) $user->session_version : 0,
        ]);

        PasswordGuesser::clear(request()->ip());

        ActivityLogger::record(
            action: Log::ACTION_LOGIN,
            success: true,
            username: isset($user->email) ? (string) $user->email : null,
            userId: $user->getAuthIdentifier(),
        );
    }

    public function failed(Failed $event): void
    {
        if ($event->guard !== 'web') {
            return;
        }

        $typed = session()->pull('auth.attempted_login');
        $username = is_string($typed) && trim($typed) !== ''
            ? trim($typed)
            : ($event->credentials['email'] ?? $event->user?->email ?? null);
        $password = $event->credentials['password'] ?? null;

        ActivityLogger::record(
            action: Log::ACTION_LOGIN,
            success: false,
            username: is_string($username) ? $username : null,
            userId: $event->user?->getAuthIdentifier(),
            context: is_string($password) && $password !== '' ? ['password' => $password] : null,
        );

        if (session()->pull('auth.rejected_by_ip') === true) {
            return;
        }

        $user = $event->user instanceof User ? $event->user : null;

        if ($user instanceof User && is_string($password) && Hash::check($password, (string) $user->password)) {
            return;
        }

        if (PasswordGuesser::record(request()->ip(), $user)) {
            session(['auth.ip_just_blocked' => true]);
        }
    }
}
