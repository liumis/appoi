<?php

declare(strict_types=1);

namespace App\Services\Espbi;

/**
 * Paciento paieška pagal asmens kodą ir jo susiję asmenys.
 * Paieška žmogaus iš gyventojų registro neimportuoja: jei kortelės kataloge nėra, rezultatas tuščias.
 */
class PatientDirectory
{
    public function __construct(private readonly EspbiClient $client)
    {
    }

    /**
     * @return array{id: string, name: string, birth: string, ref: string}
     */
    public function findByPersonalCode(string $personalCode, string $requestorId): array
    {
        $search = $this->client->get(
            '/Patient?identifier=' . rawurlencode('http://esveikata.lt/Identifier/PersonalCode|' . $personalCode),
            $requestorId,
        );
        $ids = EspbiXml::resourceIds($search->body, 'Patient');
        if (!$search->successful() || count($ids) !== 1) {
            throw new EspbiException($search, 'Pacientas kataloge nerastas. ' . $search->failureText());
        }
        $patient = $this->client->get('/Patient/' . $ids[0], $requestorId);
        $name = EspbiXml::personName($patient->body);
        if (!$patient->successful() || $name === '') {
            throw new EspbiException($patient, 'Pacientas nerastas. ' . $patient->failureText());
        }

        return [
            'id' => $ids[0],
            'name' => $name,
            'birth' => EspbiXml::birthDate($patient->body),
            'ref' => EspbiXml::versioned($patient, 'Patient', $ids[0]),
        ];
    }

    /**
     * Susiję asmenys iš paciento kortelės kontaktų.
     * Amžius skaičiuojamas pagal gimimo datos pradžią. Tuščia gimimo data nelaikoma vaiku.
     *
     * @return list<array{id: string, name: string, birth: string, relation: string, child: bool}>
     */
    public function relatedPeople(string $personalCode, string $requestorId): array
    {
        $found = $this->findByPersonalCode($personalCode, $requestorId);
        $patient = $this->client->get('/Patient/' . $found['id'], $requestorId);
        $people = [];
        if (!preg_match_all('#<contact>(.*?)</contact>#s', $patient->body, $contacts)) {
            return $people;
        }
        foreach (array_slice($contacts[1], 0, 8) as $contact) {
            if (!preg_match('#Patient/(\d+)#', $contact, $relative)) {
                continue;
            }
            preg_match('#<display value="([^"]+)"#', $contact, $display);
            $person = $this->client->get('/Patient/' . $relative[1], $requestorId);
            $name = EspbiXml::personName($person->body);
            if (!$person->successful() || $name === '') {
                continue;
            }
            $birth = EspbiXml::birthDate($person->body);
            $people[] = [
                'id' => $relative[1],
                'name' => $name,
                'birth' => $birth,
                'relation' => html_entity_decode($display[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'child' => $this->isMinor($birth),
            ];
        }

        return $people;
    }

    /**
     * Suaugusiam grąžina vaikus iki 18 metų. Jei kodas priklauso vaikui, grąžina jį patį.
     *
     * @return list<array{id: string, name: string, birth: string, relation: string, child: bool}>
     */
    public function children(string $personalCode, string $requestorId): array
    {
        $found = $this->findByPersonalCode($personalCode, $requestorId);
        if ($this->isMinor($found['birth'])) {
            return [[
                'id' => $found['id'],
                'name' => $found['name'],
                'birth' => $found['birth'],
                'relation' => 'vaikas',
                'child' => true,
            ]];
        }
        $children = [];
        foreach ($this->relatedPeople($personalCode, $requestorId) as $person) {
            if ($person['child']) {
                $children[] = $person;
            }
        }

        return $children;
    }

    private function isMinor(string $birth): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $birth, $match)) {
            return false;
        }
        $born = mktime(0, 0, 0, (int) $match[2], (int) $match[3], (int) $match[1]);

        return $born !== false && (int) date('Y') - (int) date('Y', $born) - ((int) date('md') < (int) date('md', $born) ? 1 : 0) < 18;
    }
}
