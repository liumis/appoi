<?php

namespace App\Services\Espbi;

use App\Enums\UserRole;
use App\Models\CompanySetting;
use App\Models\User;
use RuntimeException;

class EsveikataDoctors
{
    public function __construct(private readonly ?EspbiClient $client = null) {}

    /**
     * @return list<array{id: string, name: string, qualificationCode: string, qualificationName: string, local: string}>
     */
    public function list(): array
    {
        if (! CompanySetting::espbiEnabled()) {
            throw new RuntimeException('ESPBI išjungta.');
        }

        $client = $this->client ?? EspbiClient::fromSettings();
        $people = (new PractitionerDirectory($client))->all($this->requestorId());
        $local = User::query()
            ->whereNotNull('espbi_practitioner_id')
            ->get()
            ->groupBy(fn (User $user): string => (string) $user->espbi_practitioner_id);

        return array_map(function (array $person) use ($local): array {
            $names = collect($local->get($person['id'], []))
                ->map(fn (User $user): string => $user->displayName())
                ->filter()
                ->unique()
                ->values()
                ->all();

            $person['local'] = implode(', ', $names);

            return $person;
        }, $people);
    }

    private function requestorId(): string
    {
        $user = auth()->user();
        $own = trim((string) ($user instanceof User ? $user->espbi_practitioner_id : ''));

        if (preg_match('/^\d+$/', $own) === 1) {
            return $own;
        }

        $doctor = User::query()
            ->whereNotNull('espbi_practitioner_id')
            ->orderBy('id')
            ->get()
            ->first(function (User $user): bool {
                return $user->roles?->contains(UserRole::Doctor) === true
                    && preg_match('/^\d+$/', (string) $user->espbi_practitioner_id) === 1;
            });

        if ($doctor === null) {
            throw new RuntimeException('Nėra ESPBI numerio, kuriuo būtų galima paprašyti gydytojų sąrašo.');
        }

        return (string) $doctor->espbi_practitioner_id;
    }
}
