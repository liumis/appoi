<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;

class PanelAccess
{
    public static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    public static function role(?User $user = null): ?UserRole
    {
        $user ??= static::user();

        return $user?->roles
            ?->sortByDesc(fn (UserRole $role): int => $role->rank())
            ->first();
    }

    public static function allows(?User $user, string $area): bool
    {
        $role = static::role($user);

        return match ($area) {
            'calendar', 'visits' => $role !== null,
            'unsigned' => in_array($role, [UserRole::Admin, UserRole::Manager, UserRole::Doctor, UserRole::Room], true),
            'patients' => in_array($role, [UserRole::Admin, UserRole::Manager, UserRole::Registrator, UserRole::Room], true),
            'clinic', 'prices' => in_array($role, [UserRole::Admin, UserRole::Manager, UserRole::Registrator], true),
            'system' => in_array($role, [UserRole::Admin, UserRole::Manager], true),
            'settings' => $role === UserRole::Admin,
            default => false,
        };
    }

    public static function seesPhones(?User $user = null): bool
    {
        return in_array(static::role($user), [UserRole::Admin, UserRole::Manager, UserRole::Registrator], true);
    }

    public static function seesArrivedQueue(?User $user = null): bool
    {
        return in_array(static::role($user), [
            UserRole::Admin,
            UserRole::Manager,
            UserRole::Registrator,
            UserRole::Room,
        ], true);
    }

    public static function forcedDoctorId(?User $user = null): ?int
    {
        $user ??= static::user();

        return $user && static::role($user) === UserRole::Doctor ? $user->id : null;
    }

    public static function defaultCabinetId(?User $user = null): ?int
    {
        $user ??= static::user();

        return $user && static::role($user) === UserRole::Room ? $user->id : null;
    }
}
