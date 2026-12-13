<?php

namespace App\Services\Espbi;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class EspbiPin
{
    public const MISSING = 'Įveskite ESPBI PIN.';

    public const INVALID = 'ESPBI PIN sudaro 4–6 skaitmenis.';

    public const ABSENT = 'Gydytojas neturi ESPBI PIN.';

    public const WRONG = 'Neteisingas ESPBI PIN.';

    public const LOCKED = 'Per daug neteisingų ESPBI PIN bandymų. Bandykite po 15 min.';

    private const MAX_ATTEMPTS = 5;

    private const LOCK_MINUTES = 15;

    public function check(User $doctor, string $pin): void
    {
        if ($this->locked($doctor)) {
            throw new RuntimeException(self::LOCKED);
        }

        $digits = preg_replace('/\D+/', '', $pin) ?? '';

        if ($digits === '') {
            throw new RuntimeException(self::MISSING);
        }

        if (preg_match('/^\d{4,6}$/', $digits) !== 1) {
            throw new RuntimeException(self::INVALID);
        }

        if (blank($doctor->espbi_pin)) {
            throw new RuntimeException(self::ABSENT);
        }

        if (! Hash::check($digits, (string) $doctor->espbi_pin)) {
            $this->fail($doctor);
        }

        Cache::forget($this->key($doctor));
    }

    private function locked(User $doctor): bool
    {
        $until = $this->state($doctor)['locked_until'] ?? null;

        return is_string($until) && now()->lt(Carbon::parse($until));
    }

    private function fail(User $doctor): never
    {
        $attempts = (int) ($this->state($doctor)['attempts'] ?? 0) + 1;
        $locked = $attempts >= self::MAX_ATTEMPTS;

        Cache::put($this->key($doctor), [
            'attempts' => $attempts,
            'locked_until' => $locked ? now()->addMinutes(self::LOCK_MINUTES)->toIso8601String() : null,
        ], now()->addMinutes(self::LOCK_MINUTES));

        throw new RuntimeException($locked ? self::LOCKED : self::WRONG);
    }

    /**
     * @return array{attempts?: int, locked_until?: string|null}
     */
    private function state(User $doctor): array
    {
        $state = Cache::get($this->key($doctor));

        return is_array($state) ? $state : [];
    }

    private function key(User $doctor): string
    {
        return 'espbi-pin:'.$doctor->id;
    }
}
