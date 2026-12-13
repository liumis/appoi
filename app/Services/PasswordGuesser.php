<?php

namespace App\Services;

use App\Models\BlockedIp;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class PasswordGuesser
{
    public const LIMIT = 4;

    public static function record(?string $ip, ?User $user): bool
    {
        $canonical = User::canonicalIp($ip);

        if ($canonical === null || BlockedIp::contains($canonical)) {
            return BlockedIp::contains($canonical);
        }

        $state = Cache::get(self::key($canonical), ['count' => 0, 'users' => []]);
        $count = (int) ($state['count'] ?? 0) + 1;
        $users = array_values(array_unique(array_map('intval', $state['users'] ?? [])));

        if ($user instanceof User) {
            $users[] = $user->id;
            $users = array_values(array_unique($users));
        }

        if ($count <= self::LIMIT) {
            Cache::forever(self::key($canonical), ['count' => $count, 'users' => $users]);

            return false;
        }

        BlockedIp::block($canonical, '5 nesėkmingi slaptažodžio bandymai.');

        if ($users !== []) {
            User::query()->whereIn('id', $users)->increment('session_version');
        }

        Cache::forget(self::key($canonical));

        return true;
    }

    public static function clear(?string $ip): void
    {
        $canonical = User::canonicalIp($ip);

        if ($canonical !== null) {
            Cache::forget(self::key($canonical));
        }
    }

    private static function key(string $ip): string
    {
        return 'login-failures:'.$ip;
    }
}
