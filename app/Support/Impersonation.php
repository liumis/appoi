<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Log;
use App\Models\User;
use App\Services\ActivityLogger;
use Filament\Facades\Filament;

class Impersonation
{
    public const SESSION_KEY = 'impersonation.impersonator_id';

    public static function active(): bool
    {
        return static::impersonator() !== null;
    }

    public static function impersonator(): ?User
    {
        $id = session(static::SESSION_KEY);

        return filled($id) ? User::query()->find($id) : null;
    }

    public static function canStart(?User $actor = null): bool
    {
        $actor ??= PanelAccess::user();

        return $actor !== null && ! static::active() && PanelAccess::role($actor) === UserRole::Admin;
    }

    public static function canTarget(User $actor, User $target): bool
    {
        return $target->isNot($actor)
            && $target->status === UserStatus::Active
            && ! $target->isHiddenAdministrator();
    }

    /**
     * @return array<int, string>
     */
    public static function targetOptions(): array
    {
        $actor = PanelAccess::user();

        return User::query()
            ->exceptAdministrators()
            ->where('status', UserStatus::Active->value)
            ->whereKeyNot($actor?->getKey())
            ->ordered()
            ->get()
            ->mapWithKeys(fn (User $user): array => [
                $user->id => trim(($user->displayName() ?: $user->username).' ('.$user->username.', '.(PanelAccess::role($user)?->getLabel() ?? '—').')'),
            ])
            ->all();
    }

    public static function start(User $target): bool
    {
        $actor = PanelAccess::user();

        if (! $actor || ! static::canStart($actor) || ! static::canTarget($actor, $target)) {
            return false;
        }

        static::switchTo($target);
        session()->put(static::SESSION_KEY, $actor->getKey());

        ActivityLogger::record(Log::ACTION_IMPERSONATE_START, true, $target->username, $target->getKey(), [
            'impersonator' => $actor->username,
        ]);

        return true;
    }

    public static function stop(): bool
    {
        $impersonator = static::impersonator();
        $target = PanelAccess::user();

        if (! $impersonator) {
            return false;
        }

        ActivityLogger::record(Log::ACTION_IMPERSONATE_STOP, true, $target?->username, $target?->getKey(), [
            'impersonator' => $impersonator->username,
        ]);

        session()->forget(static::SESSION_KEY);
        static::switchTo($impersonator);

        return true;
    }

    private static bool $switching = false;

    /**
     * Switching users fires the login event, which must not count as a real login.
     */
    public static function switching(): bool
    {
        return static::$switching;
    }

    private static function switchTo(User $user): void
    {
        static::$switching = true;

        try {
            Filament::auth()->login($user);
        } finally {
            static::$switching = false;
        }

        session()->forget('password_hash_'.auth()->getDefaultDriver());
        session()->put('auth.session_version', $user->session_version);
    }
}
