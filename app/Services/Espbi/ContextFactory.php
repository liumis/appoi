<?php

declare(strict_types=1);

namespace App\Services\Espbi;

/**
 * Surenka paciento, specialisto, įstaigos, paskutinio atvykimo ir paskutinės diagnozės versijas.
 */
class ContextFactory
{
    public function __construct(private readonly EspbiClient $client)
    {
    }

    public function open(string $personalCode, string $requestorId, bool $needEncounter, bool $needCondition): ClinicalContext
    {
        $search = $this->client->get(
            '/Patient?identifier=' . rawurlencode('http://esveikata.lt/Identifier/PersonalCode|' . $personalCode),
            $requestorId,
        );
        $ids = EspbiXml::resourceIds($search->body, 'Patient');
        if (!$search->successful() || count($ids) !== 1) {
            throw new EspbiException($search, 'Pacientas nerastas. ' . $search->failureText());
        }

        $patientId = $ids[0];
        $patient = $this->client->get('/Patient/' . $patientId, $requestorId);
        $practitioner = $this->client->get('/Practitioner/' . $requestorId, $requestorId);
        $organization = $this->client->get('/Organization/' . $this->client->departmentId(), $requestorId);
        if (!$patient->successful() || !$practitioner->successful() || !$organization->successful()) {
            throw new EspbiException($patient, 'Nepavyko nuskaityti paciento, specialisto arba įstaigos.');
        }
        [$qualificationCode, $qualificationName] = EspbiXml::qualification($practitioner->body);
        if ($qualificationCode === '') {
            throw new EspbiException($practitioner, 'Pasirinktas specialistas neturi kvalifikacijos kodo.');
        }

        $encounterRef = '';
        if ($needEncounter) {
            $encounters = $this->client->get(
                '/Encounter?subject=' . rawurlencode($patientId) . '&serviceProvider=' . $this->client->departmentId() . '&_count=10',
                $requestorId,
            );
            $encounterIds = EspbiXml::resourceIds($encounters->body, 'Encounter');
            if ($encounterIds === []) {
                throw new EspbiException($encounters, 'Šiam pacientui atvykimo dar nėra.');
            }
            $encounterId = $encounterIds[array_key_last($encounterIds)];
            $encounter = $this->client->get('/Encounter/' . $encounterId, $requestorId);
            $encounterRef = EspbiXml::versioned($encounter, 'Encounter', $encounterId);
        }

        $conditionRef = '';
        if ($needCondition) {
            $conditions = $this->client->get('/Condition?subject=' . rawurlencode($patientId) . '&_count=10', $requestorId);
            $conditionIds = EspbiXml::resourceIds($conditions->body, 'Condition');
            if ($conditionIds === []) {
                throw new EspbiException($conditions, 'Diagnozės dar nėra.');
            }
            $conditionId = $conditionIds[array_key_last($conditionIds)];
            $condition = $this->client->get('/Condition/' . $conditionId, $requestorId);
            $conditionRef = EspbiXml::versioned($condition, 'Condition', $conditionId);
        }

        return new ClinicalContext(
            $patientId,
            EspbiXml::versioned($patient, 'Patient', $patientId),
            EspbiXml::versioned($practitioner, 'Practitioner', $requestorId),
            EspbiXml::versioned($organization, 'Organization', $this->client->departmentId()),
            $qualificationCode,
            $qualificationName,
            $encounterRef,
            $conditionRef,
        );
    }
}
