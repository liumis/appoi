<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Log;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class FosUserImporter
{
    /**
     * @param  iterable<int, array<string, mixed>>  $rows
     * @return array{created: int, updated: int, logins: int}
     */
    public function importMany(iterable $rows): array
    {
        $hasher = Hash::driver('bcrypt');
        $rounds = (int) config('hashing.bcrypt.rounds');
        $hasher->setRounds(max($rounds, 13));

        $result = ['created' => 0, 'updated' => 0, 'logins' => 0];

        try {
            foreach ($rows as $row) {
                $outcome = $this->importOne($row);
                $result[$outcome['existed'] ? 'updated' : 'created']++;
                $result['logins'] += $outcome['login'] ? 1 : 0;
            }
        } finally {
            $hasher->setRounds($rounds);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{existed: bool, login: bool}
     */
    public function importOne(array $row): array
    {
        $email = $this->email($row);
        $name = trim((string) ($row['first_name'] ?? ''));
        $surname = $this->blankToNull($row['last_name'] ?? null);

        if ($name === '') {
            $name = $surname ?? 'user';
        }

        $username = Usernames::available($name, $surname, $this->takenUsernames($email));
        $existed = User::query()->where('email', $email)->exists();

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'username' => $username,
                'name' => $name,
                'surname' => $surname,
                'phone' => $this->blankToNull($row['phone'] ?? null),
                'position' => $this->blankToNull($row['position'] ?? null),
                'status' => $this->status((int) ($row['enabled'] ?? 0), (int) ($row['is_delete'] ?? 0)),
                'roles' => $this->roles($row['roles'] ?? null),
                'password' => $this->password($row['password'] ?? null),
            ],
        );

        return [
            'existed' => $existed,
            'login' => $this->rememberLogin($user, $row['last_login'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function email(array $row): string
    {
        $email = trim((string) ($row['email_canonical'] ?? ''));

        if ($email === '') {
            $email = Str::lower(trim((string) ($row['email'] ?? '')));
        }

        return $email;
    }

    /**
     * @return array<string, true>
     */
    private function takenUsernames(string $email): array
    {
        return User::query()
            ->when($email !== '', fn ($query) => $query->where('email', '!=', $email))
            ->pluck('username')
            ->mapWithKeys(fn (string $username): array => [$username => true])
            ->all();
    }

    private function status(int $enabled, int $deleted): UserStatus
    {
        if ($deleted === 1) {
            return UserStatus::Archived;
        }

        if ($enabled !== 1) {
            return UserStatus::Disabled;
        }

        return UserStatus::Active;
    }

    /**
     * @return list<UserRole>
     */
    private function roles(mixed $roles): array
    {
        $mapped = [];

        foreach ($this->roleNames($roles) as $role) {
            $ours = match ($role) {
                'ROLE_GLOBAL_ADMIN' => UserRole::Admin,
                'ROLE_ACOUNT_ADMIN' => UserRole::Doctor,
                'ROLE_LEADER_GUIDE' => UserRole::Room,
                'ROLE_GUIDE', 'ROLE_CEO' => UserRole::Manager,
                'ROLE_RECEPTION' => UserRole::Registrator,
                default => null,
            };

            if ($ours instanceof UserRole) {
                $mapped[$ours->value] = $ours;
            }
        }

        return array_values($mapped);
    }

    /**
     * @return list<string>
     */
    private function roleNames(mixed $roles): array
    {
        if (is_string($roles)) {
            $roles = unserialize($roles, ['allowed_classes' => false]);
        }

        if (! is_array($roles)) {
            return [];
        }

        return array_values(array_filter($roles, is_string(...)));
    }

    private function password(mixed $password): string
    {
        if (is_string($password) && preg_match('/^\$2[aby]\$/', $password) === 1) {
            return $password;
        }

        return Hash::make(Str::random(40));
    }

    private function rememberLogin(User $user, mixed $lastLogin): bool
    {
        $at = $this->blankToNull(is_string($lastLogin) ? $lastLogin : null);

        $existing = Log::query()
            ->where('user_id', $user->id)
            ->where('action', Log::ACTION_LOGIN)
            ->where('context->source', 'fos_user')
            ->first();

        if ($at === null) {
            $existing?->delete();

            return false;
        }

        $log = $existing ?? new Log;
        $log->forceFill([
            'user_id' => $user->id,
            'username' => $user->username,
            'action' => Log::ACTION_LOGIN,
            'success' => true,
            'ip' => null,
            'user_agent' => null,
            'context' => ['source' => 'fos_user'],
            'created_at' => $at,
        ])->save();

        return true;
    }

    private function blankToNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
