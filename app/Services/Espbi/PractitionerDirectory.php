<?php

declare(strict_types=1);

namespace App\Services\Espbi;

/**
 * Specialisto kortelė. requestorId yra įdarbinimo numeris, ne asmens kodas.
 */
class PractitionerDirectory
{
    public function __construct(private readonly EspbiClient $client)
    {
    }

    /**
     * @return array{id: string, name: string, qualificationCode: string, qualificationName: string, ref: string}
     */
    public function find(string $requestorId): array
    {
        $practitioner = $this->client->get('/Practitioner/' . $requestorId, $requestorId);
        $name = EspbiXml::personName($practitioner->body);
        [$code, $title] = EspbiXml::qualification($practitioner->body);
        if (!$practitioner->successful() || $name === '') {
            throw new EspbiException($practitioner, 'Specialistas nerastas. ' . $practitioner->failureText());
        }

        return [
            'id' => $requestorId,
            'name' => $name,
            'qualificationCode' => $code,
            'qualificationName' => $title,
            'ref' => EspbiXml::versioned($practitioner, 'Practitioner', $requestorId),
        ];
    }
}
