<?php

namespace App\Services\Espbi;

use App\Models\Log;
use App\Models\User;
use App\Notifications\ConfirmArrivalCode;
use App\Services\ActivityLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Throwable;

class DoctorArrivalAuth
{
    public const SESSION_KEY = 'espbi_arrival_auth';

    public const CODE_MINUTES = 15;

    public const MISSING = 'Įveskite gydytojo kodą.';

    public const INVALID = 'Gydytojo kodą sudaro 6 skaitmenys.';

    public const WRONG = 'Neteisingas gydytojo kodas.';

    public const EXPIRED = 'Kodas nebegalioja. Paprašykite naujo kodo.';

    public const ABSENT = 'Pirmiausia paprašykite gydytojo kodo.';

    public const LOCKED = 'Per daug neteisingų kodų. Paprašykite naujo kodo.';

    public const UNCONFIRMED = 'Patvirtinkite atvykimą gydytojo kodu.';

    public const NO_EMAIL = 'Gydytojas neturi el. pašto.';

    public const SEND_FAILED = 'Kodo išsiųsti nepavyko.';

    private const MAX_ATTEMPTS = 5;

    public function confirmed(User $doctor): bool
    {
        $until = $this->state()['grants'][(string) $doctor->id]['until'] ?? null;

        return is_string($until) && now()->lt(Carbon::parse($until));
    }

    public function assertConfirmed(User $doctor): void
    {
        if (! $this->confirmed($doctor)) {
            throw new RuntimeException(self::UNCONFIRMED);
        }
    }

    public function request(User $doctor): void
    {
        if (blank($doctor->email)) {
            throw new RuntimeException(self::NO_EMAIL);
        }

        $state = $this->state();
        $pending = $state['pending'][(string) $doctor->id] ?? null;

        if (is_array($pending) && is_string($pending['expires_at'] ?? null) && now()->lt(Carbon::parse($pending['expires_at']))) {
            return;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $requester = auth()->user();
        $requesterName = $requester instanceof User
            ? ($requester->listedName() ?: $requester->displayName() ?: 'Kabinetas')
            : 'Kabinetas';

        try {
            $doctor->notify(new ConfirmArrivalCode(
                $code,
                self::CODE_MINUTES,
                $doctor->listedName() ?: $doctor->displayName() ?: 'gydytojas',
                $requesterName,
            ));
        } catch (Throwable) {
            $this->log($doctor, false, 'request');

            throw new RuntimeException(self::SEND_FAILED);
        }

        $state['pending'][(string) $doctor->id] = [
            'hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::CODE_MINUTES)->toIso8601String(),
            'attempts' => 0,
        ];
        $this->store($state);
        $this->log($doctor, true, 'request');
    }

    public function confirm(User $doctor, string $code): void
    {
        $digits = preg_replace('/\D+/', '', $code) ?? '';

        if ($digits === '') {
            throw new RuntimeException(self::MISSING);
        }

        if (preg_match('/^\d{6}$/', $digits) !== 1) {
            throw new RuntimeException(self::INVALID);
        }

        $state = $this->state();
        $pending = $state['pending'][(string) $doctor->id] ?? null;

        if (! is_array($pending) || ! is_string($pending['hash'] ?? null)) {
            $this->log($doctor, false, 'verify');

            throw new RuntimeException(self::ABSENT);
        }

        if (! is_string($pending['expires_at'] ?? null) || now()->gte(Carbon::parse($pending['expires_at']))) {
            unset($state['pending'][(string) $doctor->id]);
            $this->store($state);
            $this->log($doctor, false, 'verify');

            throw new RuntimeException(self::EXPIRED);
        }

        if (! Hash::check($digits, $pending['hash'])) {
            $attempts = (int) ($pending['attempts'] ?? 0) + 1;

            if ($attempts >= self::MAX_ATTEMPTS) {
                unset($state['pending'][(string) $doctor->id]);
                $this->store($state);
                $this->log($doctor, false, 'verify');

                throw new RuntimeException(self::LOCKED);
            }

            $pending['attempts'] = $attempts;
            $state['pending'][(string) $doctor->id] = $pending;
            $this->store($state);
            $this->log($doctor, false, 'verify');

            throw new RuntimeException(self::WRONG);
        }

        unset($state['pending'][(string) $doctor->id]);
        $state['grants'][(string) $doctor->id] = [
            'until' => $this->windowEndsAt()->toIso8601String(),
        ];
        $this->store($state);
        $this->log($doctor, true, 'verify');
    }

    public function windowEndsAt(?Carbon $at = null): Carbon
    {
        $at = ($at ?? now())->copy()->timezone((string) config('app.timezone'));
        $morning = $at->copy()->startOfDay()->setTime(8, 0);
        $evening = $at->copy()->startOfDay()->setTime(20, 0);

        if ($at->lt($morning)) {
            return $morning;
        }

        if ($at->lt($evening)) {
            return $evening;
        }

        return $morning->addDay();
    }

    /**
     * @return array{session_id: string, user_id: int, grants: array<string, array{until?: string}>, pending: array<string, array<string, mixed>>}
     */
    private function state(): array
    {
        $empty = [
            'session_id' => (string) session()->getId(),
            'user_id' => (int) auth()->id(),
            'grants' => [],
            'pending' => [],
        ];
        $state = session(self::SESSION_KEY);

        if (! is_array($state)) {
            return $empty;
        }

        if (($state['session_id'] ?? null) !== $empty['session_id'] || (int) ($state['user_id'] ?? 0) !== $empty['user_id']) {
            return $empty;
        }

        return [
            'session_id' => $empty['session_id'],
            'user_id' => $empty['user_id'],
            'grants' => is_array($state['grants'] ?? null) ? $state['grants'] : [],
            'pending' => is_array($state['pending'] ?? null) ? $state['pending'] : [],
        ];
    }

    /**
     * @param  array{session_id: string, user_id: int, grants: array<string, mixed>, pending: array<string, mixed>}  $state
     */
    private function store(array $state): void
    {
        session([self::SESSION_KEY => $state]);
    }

    private function log(User $doctor, bool $success, string $type): void
    {
        $user = auth()->user();

        ActivityLogger::record(
            action: Log::ACTION_ESVEIKATA_ARRIVAL_CODE,
            success: $success,
            username: $user instanceof User ? $user->email : null,
            userId: $user?->getAuthIdentifier(),
            context: [
                'type' => $type,
                'doctor_id' => $doctor->id,
            ],
        );
    }
}
