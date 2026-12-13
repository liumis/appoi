<?php

namespace App\Services;

use App\Models\Log;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class Usernames
{
    public static function latin(string $value): string
    {
        return strtr($value, [
            'ą' => 'a', 'č' => 'c', 'ę' => 'e', 'ė' => 'e', 'į' => 'i', 'š' => 's', 'ų' => 'u', 'ū' => 'u', 'ž' => 'z',
            'Ą' => 'A', 'Č' => 'C', 'Ę' => 'E', 'Ė' => 'E', 'Į' => 'I', 'Š' => 'S', 'Ų' => 'U', 'Ū' => 'U', 'Ž' => 'Z',
        ]);
    }

    public static function slug(string $value): string
    {
        $value = mb_strtolower(self::latin(trim($value)), 'UTF-8');
        $value = preg_replace('/[^\p{L}\p{N}]+/u', '', $value) ?? '';

        return $value;
    }

    /**
     * @param  array<string, true>  $taken
     */
    public static function available(string $name, ?string $surname, array $taken): string
    {
        $short = self::slug($name);
        $full = self::slug($name.($surname ?? ''));

        if ($short === '') {
            $short = $full !== '' ? $full : 'user';
        }

        if (! isset($taken[$short])) {
            return $short;
        }

        $candidate = $full !== '' ? $full : $short;

        if (! isset($taken[$candidate])) {
            return $candidate;
        }

        $suffix = 2;

        while (isset($taken[$candidate.$suffix])) {
            $suffix++;
        }

        return $candidate.$suffix;
    }

    /**
     * @param  iterable<int, array{id: int|string, name: string, surname?: string|null, status?: string|null}>  $people
     * @return array<int|string, string>
     */
    public static function assign(iterable $people): array
    {
        $rows = [];

        foreach ($people as $person) {
            $rows[] = $person;
        }

        usort($rows, function (array $left, array $right): int {
            $rank = ['active' => 0, 'disabled' => 1, 'archived' => 2];

            return [
                $rank[$left['status'] ?? 'active'] ?? 9,
                $left['id'],
            ] <=> [
                $rank[$right['status'] ?? 'active'] ?? 9,
                $right['id'],
            ];
        });

        $taken = [];
        $assigned = [];

        foreach ($rows as $person) {
            $username = self::available(
                (string) $person['name'],
                $person['surname'] ?? null,
                $taken,
            );
            $taken[$username] = true;
            $assigned[$person['id']] = $username;
        }

        return $assigned;
    }

    public static function apply(): int
    {
        $users = User::query()->orderBy('id')->get();
        $assigned = self::assign($users->map(fn (User $user): array => [
            'id' => $user->id,
            'name' => $user->name,
            'surname' => $user->surname,
            'status' => $user->status->value,
        ]));

        $previous = $users->mapWithKeys(fn (User $user): array => [
            $user->id => $user->username,
        ]);

        $changed = 0;

        DB::transaction(function () use ($users, $assigned, $previous, &$changed): void {
            foreach ($users as $user) {
                $user->username = 'tmp-'.$user->id;
                $user->save();
            }

            foreach ($users as $user) {
                $next = $assigned[$user->id];
                $old = $previous[$user->id];

                if ($old !== $next) {
                    Log::query()
                        ->where('user_id', $user->id)
                        ->where('username', $old)
                        ->update(['username' => $next]);
                    $changed++;
                }

                $user->username = $next;
                $user->save();
            }
        });

        return $changed;
    }

    public static function latinizeStored(): int
    {
        $users = User::query()->orderBy('id')->get();
        $previous = [];
        $next = [];
        $reserved = [];

        foreach ($users as $user) {
            $previous[$user->id] = $user->username;
            $latin = self::latin($user->username);

            if ($latin === $user->username) {
                $reserved[$user->username] = true;
                $next[$user->id] = $user->username;
            }
        }

        foreach ($users as $user) {
            if (isset($next[$user->id])) {
                continue;
            }

            $base = self::latin($previous[$user->id]);
            $candidate = $base;
            $suffix = 2;

            while (isset($reserved[$candidate])) {
                $candidate = $base.$suffix;
                $suffix++;
            }

            $reserved[$candidate] = true;
            $next[$user->id] = $candidate;
        }

        $changed = 0;

        DB::transaction(function () use ($users, $previous, $next, &$changed): void {
            foreach ($users as $user) {
                if ($previous[$user->id] === $next[$user->id]) {
                    continue;
                }

                $user->username = 'tmp-'.$user->id;
                $user->save();
            }

            foreach ($users as $user) {
                $old = $previous[$user->id];
                $username = $next[$user->id];

                if ($old === $username) {
                    continue;
                }

                Log::query()
                    ->where('username', $old)
                    ->update(['username' => $username]);

                $user->username = $username;
                $user->save();
                $changed++;
            }
        });

        return $changed;
    }
}
