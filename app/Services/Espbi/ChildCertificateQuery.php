<?php

declare(strict_types=1);

namespace App\Services\Espbi;

/**
 * Vaiko sveikatos pažymos skaitymas.
 * Užduotis sukuria tėvas gyventojo portale. Ši klasė jų nekuria ir pažymos dokumento nesiunčia.
 */
class ChildCertificateQuery
{
    public function __construct(private readonly EspbiClient $client)
    {
    }

    /**
     * I dalis yra Order.type 10, II dalis yra Order.type 11.
     * Odontologo pažymų skaičius imamas iš Composition tipo 274410002.
     *
     * @return array{partOne: int, partTwo: int, certificates: int}
     */
    public function tasks(string $childId, string $requestorId): array
    {
        $partOne = $this->client->get('/Order?subject=' . rawurlencode($childId) . '&type=10&_count=20', $requestorId);
        $partTwo = $this->client->get('/Order?subject=' . rawurlencode($childId) . '&type=11&_count=20', $requestorId);
        $certificates = $this->client->get('/Composition?subject=' . rawurlencode($childId) . '&type=274410002&_count=20', $requestorId);
        if (!$partOne->successful() || !$partTwo->successful() || !$certificates->successful()) {
            throw new EspbiException($partOne, 'Užduočių nuskaityti nepavyko. HTTP ' . $partOne->code . ' / ' . $partTwo->code . ' / ' . $certificates->code);
        }

        return [
            'partOne' => count(EspbiXml::resourceIds($partOne->body, 'Order')),
            'partTwo' => count(EspbiXml::resourceIds($partTwo->body, 'Order')),
            'certificates' => count(EspbiXml::resourceIds($certificates->body, 'Composition')),
        ];
    }

    /**
     * Šeimos gydytojo ir odontologo pažymos nuo 2010 m., galiojančios ir negaliojančios.
     *
     * @return list<array{part: string, created: string, status: string, until: string, verdict: string}>
     */
    public function papers(string $childId, string $requestorId): array
    {
        $types = [
            '171387006' => 'Šeimos gydytojo dalis',
            '274410002' => 'Odontologo dalis',
        ];
        $rows = [];
        foreach ($types as $code => $label) {
            $found = $this->client->get(
                '/DocumentReference?subject=' . rawurlencode($childId) . '&type=' . $code . '&date_from=2010-01-01&_count=50',
                $requestorId,
            );
            if (!$found->successful()) {
                throw new EspbiException($found, $label . ' pažymų nuskaityti nepavyko. ' . $found->failureText());
            }
            if (!preg_match_all('#<entry\b[^>]*>(.*?)</entry>#s', $found->body, $entries)) {
                continue;
            }
            foreach ($entries[1] as $entry) {
                if (!str_contains($entry, '<type>')) {
                    continue;
                }
                $created = '';
                $status = '';
                $until = '';
                if (preg_match('#<(?:created|indexed) value="(\d{4}-\d{2}-\d{2})#', $entry, $match)) {
                    $created = $match[1];
                }
                if (preg_match('#<status value="([^"]+)"#', $entry, $match)) {
                    $status = $match[1];
                }
                if (preg_match('#<end value="(\d{4}-\d{2}-\d{2})#', $entry, $match)) {
                    $until = $match[1];
                }
                $expired = $until !== '' && $until < date('Y-m-d');
                $invalid = in_array($status, ['superseded', 'entered-in-error', 'cancelled', 'error'], true);
                if ($invalid || $expired) {
                    $verdict = $expired ? 'negalioja nuo ' . $until : 'negalioja';
                } elseif ($status === 'current' || $status === '') {
                    $verdict = $until === '' ? 'galioja, pabaiga nenurodyta' : 'galioja iki ' . $until;
                } else {
                    $verdict = $status;
                }
                $rows[] = [
                    'part' => $label,
                    'created' => $created,
                    'status' => $status,
                    'until' => $until,
                    'verdict' => $verdict,
                ];
            }
        }
        usort($rows, fn (array $a, array $b): int => strcmp($b['created'], $a['created']));

        return $rows;
    }
}
