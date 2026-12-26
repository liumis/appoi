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
        $people = $this->fetch($client);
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

    /**
     * @return list<array{id: string, name: string, qualificationCode: string, qualificationName: string}>
     */
    private function fetch(EspbiClient $client): array
    {
        $directory = new PractitionerDirectory($client);
        $mismatch = null;

        foreach ($this->requestorIds() as $requestorId) {
            try {
                return $directory->all($requestorId);
            } catch (EspbiException $exception) {
                if (! $this->wrongOrganization($exception)) {
                    throw $exception;
                }

                $mismatch = $exception;
            }
        }

        if ($mismatch !== null) {
            throw new EspbiException(
                $mismatch->response,
                'Gydytojų sąrašo gauti nepavyko: nė vienas išsaugotas ESPBI numeris nepriklauso šiai įstaigai. Įrašykite bent vieną šios aplinkos gydytojo ESPBI numerį.',
            );
        }

        throw new RuntimeException('Nėra ESPBI numerio, kuriuo būtų galima paprašyti gydytojų sąrašo.');
    }

    /**
     * @return list<string>
     */
    private function requestorIds(): array
    {
        $ids = [];
        $user = auth()->user();
        $own = trim((string) ($user instanceof User ? $user->espbi_practitioner_id : ''));

        if (preg_match('/^\d+$/', $own) === 1) {
            $ids[] = $own;
        }

        $others = User::query()
            ->whereNotNull('espbi_practitioner_id')
            ->orderBy('id')
            ->get()
            ->filter(function (User $user): bool {
                return preg_match('/^\d+$/', (string) $user->espbi_practitioner_id) === 1
                    && (
                        $user->roles?->contains(UserRole::Doctor) === true
                        || $user->roles?->contains(UserRole::Admin) === true
                    );
            })
            ->map(fn (User $user): string => (string) $user->espbi_practitioner_id)
            ->all();

        return array_values(array_unique([...$ids, ...$others]));
    }

    private function wrongOrganization(EspbiException $exception): bool
    {
        $text = $exception->getMessage().' '.$exception->response->failureText();

        return $exception->response->code === 400
            && str_contains($text, 'atstovaujama įstaiga');
    }
}
