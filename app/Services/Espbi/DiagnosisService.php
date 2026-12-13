<?php

declare(strict_types=1);

namespace App\Services\Espbi;

/**
 * Paciento diagnozių skaitymas ir naujos diagnozės kūrimas.
 * Kūrimas vyksta per E025 paketą, nes ESPBI diagnozę priima kartu su aprašymu.
 */
class DiagnosisService
{
    public function __construct(
        private readonly EspbiClient $client,
        private readonly PatientDirectory $patients,
        private readonly VisitDocument $visits,
    ) {
    }

    /**
     * Grąžina paciento kortelėje jau esančias diagnozes.
     * Nieko nekuria. Tas pats TLK kodas, kol ankstesnė diagnozė neatšaukta, antrą kartą nekuriamas.
     *
     * @return list<array{id: string, code: string, title: string, clinicalStatus: string, recorded: string}>
     */
    public function list(string $personalCode, string $requestorId): array
    {
        $patient = $this->patients->findByPersonalCode($personalCode, $requestorId);
        $response = $this->client->get('/Condition?subject=' . rawurlencode($patient['id']) . '&_count=50', $requestorId);
        if (!$response->successful()) {
            throw new EspbiException($response, 'Diagnozių nuskaityti nepavyko. ' . $response->failureText());
        }

        $items = [];
        if (!preg_match_all('#<Condition\b[^>]*>(.*?)</Condition>#s', $response->body, $conditions)) {
            return $items;
        }
        foreach ($conditions[1] as $condition) {
            $id = '';
            if (preg_match('#Condition/(\d+)#', $condition, $match)) {
                $id = $match[1];
            }
            $code = '';
            $title = '';
            if (preg_match('#TLK-10-AM"/>\s*<code value="([^"]+)"(?:/>|>)\s*(?:<display value="([^"]*)")?#s', $condition, $match)) {
                $code = $match[1];
                $title = html_entity_decode($match[2] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            $clinicalStatus = '';
            if (preg_match('#clinicalStatus".*?<code value="([^"]+)"#s', $condition, $match)) {
                $clinicalStatus = $match[1];
            }
            $recorded = '';
            if (preg_match('#recordedDate"><valueDateTime value="(\d{4}-\d{2}-\d{2})#', $condition, $match) || preg_match('#<dateAsserted value="(\d{4}-\d{2}-\d{2})#', $condition, $match)) {
                $recorded = $match[1];
            }
            if ($id === '' && $code === '') {
                continue;
            }
            $items[] = [
                'id' => $id,
                'code' => $code,
                'title' => $title,
                'clinicalStatus' => $clinicalStatus,
                'recorded' => $recorded,
            ];
        }

        return $items;
    }

    /**
     * Sukuria diagnozę E025 dokumento viduje. Grąžintame atsakyme yra ir Composition, ir Condition nuorodos.
     *
     * @param array{complaint: string, anamnesis: string, objective: string, plan?: string, tests?: string, treatment: string, recommendations: string, remarks?: string} $visit
     * @param array{code: string, type: string, status: string, verification: string, severity?: string, date: string, notes?: string, circumstances?: string} $diagnosis
     */
    public function create(string $personalCode, string $requestorId, array $visit, array $diagnosis): EspbiResponse
    {
        return $this->visits->create($personalCode, $requestorId, $visit, $diagnosis);
    }
}
