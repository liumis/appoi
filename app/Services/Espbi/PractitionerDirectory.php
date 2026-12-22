<?php

declare(strict_types=1);

namespace App\Services\Espbi;

/**
 * Specialisto kortelė. requestorId yra įdarbinimo numeris, ne asmens kodas.
 */
class PractitionerDirectory
{
    public function __construct(private readonly EspbiClient $client) {}

    /**
     * @return array{id: string, name: string, qualificationCode: string, qualificationName: string, ref: string}
     */
    public function find(string $requestorId): array
    {
        $practitioner = $this->client->get('/Practitioner/'.$requestorId, $requestorId);
        $name = EspbiXml::personName($practitioner->body);
        [$code, $title] = EspbiXml::qualification($practitioner->body);
        if (! $practitioner->successful() || $name === '') {
            throw new EspbiException($practitioner, 'Specialistas nerastas. '.$practitioner->failureText());
        }

        return [
            'id' => $requestorId,
            'name' => $name,
            'qualificationCode' => $code,
            'qualificationName' => $title,
            'ref' => EspbiXml::versioned($practitioner, 'Practitioner', $requestorId),
        ];
    }

    /**
     * Įstaigos specialistai iš tuo metu įjungtos ESPBI aplinkos.
     *
     * @return list<array{id: string, name: string, qualificationCode: string, qualificationName: string}>
     */
    public function all(string $requestorId): array
    {
        $path = '/Practitioner?organization='.rawurlencode($this->client->departmentId()).'&_count=200';
        $people = [];

        for ($page = 0; $page < 20 && $path !== ''; $page++) {
            $response = $this->client->get($path, $requestorId);

            if (! $response->successful()) {
                throw new EspbiException(
                    $response,
                    'Gydytojų sąrašo gauti nepavyko (org. '.$this->client->departmentId().'). '.$response->failureText(),
                );
            }

            foreach ($this->entries($response->body) as $person) {
                $people[$person['id']] = $person;
            }

            $path = $this->nextUrl($response->body);
        }

        $list = array_values($people);
        usort($list, fn (array $left, array $right): int => [$left['name'], $left['id']] <=> [$right['name'], $right['id']]);

        return $list;
    }

    /**
     * @return list<array{id: string, name: string, qualificationCode: string, qualificationName: string}>
     */
    private function entries(string $xml): array
    {
        $people = [];

        foreach (preg_split('/<entry>/', $xml) ?: [] as $chunk) {
            if (! preg_match('#Practitioner/(\d+)#', $chunk, $match)) {
                continue;
            }

            [$code, $title] = EspbiXml::qualification($chunk);
            $people[] = [
                'id' => $match[1],
                'name' => EspbiXml::personName($chunk),
                'qualificationCode' => $code,
                'qualificationName' => $title,
            ];
        }

        return $people;
    }

    private function nextUrl(string $xml): string
    {
        if (preg_match('#<relation value="next"\s*/>\s*<url value="([^"]+)"#', $xml, $match)) {
            return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        if (preg_match('#<url value="([^"]+)"\s*/>\s*<relation value="next"#', $xml, $match)) {
            return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return '';
    }
}
