<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\Email\Concerns\InteractsWithEmailAuthentication;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

class User extends Authenticatable implements FilamentUser, HasEmailAuthentication
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, InteractsWithEmailAuthentication, Notifiable, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'username',
        'name',
        'surname',
        'email',
        'has_email_authentication',
        'phone',
        'status',
        'position',
        'roles',
        'espbi_practitioner_id',
        'espbi_pin',
        'espbi_enabled',
        'color',
        'allowed_ips',
        'session_days',
        'password',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'espbi_pin',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'espbi_pin' => 'hashed',
            'espbi_enabled' => 'boolean',
            'status' => UserStatus::class,
            'roles' => AsEnumCollection::of(UserRole::class),
            'allowed_ips' => 'array',
            'session_days' => 'integer',
            'session_version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (User $user): bool {
            return $user->isNot(auth()->user());
        });
    }

    public function displayName(): string
    {
        return trim($this->name.' '.($this->surname ?? ''));
    }

    /**
     * Administrator accounts stay out of every list and label.
     */
    public function listedName(): ?string
    {
        return $this->isHiddenAdministrator() ? null : $this->displayName();
    }

    public function isHiddenAdministrator(): bool
    {
        return $this->roles?->contains(UserRole::Admin) === true;
    }

    public function usesEspbi(): bool
    {
        return CompanySetting::espbiEnabled()
            && $this->roles?->contains(UserRole::Doctor) === true
            && $this->espbi_enabled;
    }

    public function scopeOrdered(Builder $query): Builder
    {
        $numeric = $query->getConnection()->getDriverName() === 'mysql'
            ? 'CAST(name AS UNSIGNED)'
            : 'CAST(name AS INTEGER)';

        return $query->orderByRaw($numeric)->orderBy('name')->orderBy('surname');
    }

    public static function isUpcomingVisit(?Carbon $starts): bool
    {
        return $starts === null || $starts->greaterThanOrEqualTo(now()->startOfDay());
    }

    /**
     * Administrator accounts stay out of every choice list.
     */
    public function scopeExceptAdministrators(Builder $query, int|string|null $keepId = null): Builder
    {
        return $query->where(function (Builder $query) use ($keepId): void {
            $query->where(function (Builder $query): void {
                $query->whereNull('roles')
                    ->orWhereJsonDoesntContain('roles', UserRole::Admin->value);
            });

            if (filled($keepId)) {
                $query->orWhere($query->qualifyColumn('id'), $keepId);
            }
        });
    }

    /**
     * Archived doctors stay available for a past visit, and for the doctor already saved on a record.
     */
    public function scopeForVisitChoice(Builder $query, ?Carbon $starts, ?int $keepId = null): Builder
    {
        $query->exceptAdministrators($keepId);

        if (! static::isUpcomingVisit($starts)) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($keepId): void {
            $query->where('status', '!=', UserStatus::Archived->value);

            if ($keepId) {
                $query->orWhere($query->qualifyColumn('id'), $keepId);
            }
        });
    }

    /**
     * Doctor filters list everyone who is not archived. Archived means they no longer work.
     */
    public function scopeForDoctorList(Builder $query, bool $includeArchived, int|string|null $keepId = null): Builder
    {
        $query->exceptAdministrators($keepId);

        if ($includeArchived) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($keepId): void {
            $query->where($query->qualifyColumn('status'), '!=', UserStatus::Archived->value);

            if (filled($keepId)) {
                $query->orWhere($query->qualifyColumn('id'), $keepId);
            }
        });
    }

    /**
     * @return array<int|string, string>
     */
    public static function doctorChoices(bool $includeArchived, int|string|null $keepId = null): array
    {
        return static::query()
            ->whereJsonContains('roles', UserRole::Doctor->value)
            ->forDoctorList($includeArchived, $keepId)
            ->ordered()
            ->get()
            ->mapWithKeys(fn (User $user): array => [$user->id => $user->listedName() ?: '—'])
            ->all();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function hasIpRestriction(): bool
    {
        return $this->allowedIpList() !== [];
    }

    public const MAX_SESSION_DAYS = 365;

    public function sessionDays(): int
    {
        if ($this->session_days > 0) {
            return min($this->session_days, self::MAX_SESSION_DAYS);
        }

        return $this->hasIpRestriction() ? self::MAX_SESSION_DAYS : 1;
    }

    public function allowsIp(?string $ip): bool
    {
        $allowed = $this->allowedIpList();

        if ($allowed === []) {
            return true;
        }

        $needle = static::canonicalIp($ip);

        if ($needle === null) {
            return false;
        }

        foreach ($allowed as $candidate) {
            if (static::canonicalIp($candidate) === $needle) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function allowedIpList(): array
    {
        $ips = $this->allowed_ips;

        if (! is_array($ips)) {
            return [];
        }

        return array_values(array_filter($ips, is_string(...)));
    }

    /**
     * @return list<string>
     */
    public static function ipTokens(mixed $value): array
    {
        $raw = is_array($value)
            ? $value
            : (preg_split('/[\s,;]+/u', trim((string) $value)) ?: []);

        return array_values(array_filter(
            array_map(fn (mixed $ip): string => trim((string) $ip), $raw),
            fn (string $ip): bool => $ip !== '',
        ));
    }

    /**
     * @return list<string>
     */
    public static function normalizeAllowedIps(mixed $value): array
    {
        $ips = [];

        foreach (static::ipTokens($value) as $token) {
            $canonical = static::canonicalIp($token);

            if ($canonical !== null) {
                $ips[] = $canonical;
            }
        }

        return array_values(array_unique($ips));
    }

    public static function canonicalIp(?string $ip): ?string
    {
        $ip = trim((string) $ip);

        if ($ip === '') {
            return null;
        }

        $packed = @inet_pton($ip);

        if ($packed === false) {
            return null;
        }

        $canonical = inet_ntop($packed);

        return $canonical === false ? null : $canonical;
    }

    public function logs(): HasMany
    {
        return $this->hasMany(Log::class);
    }

    /**
     * One account for a login, an email address, or a phone number.
     * A phone shared by several accounts matches nobody.
     */
    public static function findForLogin(string $login): ?self
    {
        $login = trim($login);

        if ($login === '') {
            return null;
        }

        $rows = static::query()->get(['id', 'username', 'email', 'phone']);

        if (str_contains($login, '@')) {
            $email = mb_strtolower($login);
            $match = $rows->first(fn (self $user): bool => mb_strtolower($user->email) === $email);

            return $match ? static::query()->find($match->id) : null;
        }

        $needle = mb_strtolower($login);
        $phoneKey = static::phoneKey($login);

        $ids = $rows
            ->filter(function (self $user) use ($needle, $phoneKey): bool {
                if (mb_strtolower((string) $user->username) === $needle) {
                    return true;
                }

                return $phoneKey !== null && static::phoneKey($user->phone) === $phoneKey;
            })
            ->pluck('id')
            ->unique()
            ->values();

        if ($ids->count() !== 1) {
            return null;
        }

        return static::query()->find($ids->first());
    }

    public static function phoneKey(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if (strlen($digits) === 9 && str_starts_with($digits, '8')) {
            $digits = '370'.substr($digits, 1);
        }

        if (strlen($digits) < 8) {
            return null;
        }

        return $digits;
    }

    public function lastSuccessfulLogin(): HasOne
    {
        return $this->hasOne(Log::class)->ofMany(
            ['created_at' => 'max', 'id' => 'max'],
            function (Builder $query): void {
                $query
                    ->where('action', Log::ACTION_LOGIN)
                    ->where('success', true);
            },
        );
    }
}
