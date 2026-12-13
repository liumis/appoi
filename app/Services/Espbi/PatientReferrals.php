<?php

namespace App\Services\Espbi;

/**
 * Galiojantys paciento siuntimai konsultuoti, tirti ir gydyti.
 * Skaito ESPBI ir nieko ten nesiunčia. Popierinis siuntimas čia nepatenka.
 */
class PatientReferrals
{
    public const VALID_DAYS = 180;

    public function __construct(
        private readonly EspbiClient $client,
        private readonly PatientDirectory $patients,
    ) {}

    /**
     * @return list<array{ref: string, date: string, target: string, status: string, label: string}>
     */
    public function valid(string $personalCode, string $requestorId): array
    {
        $patient = $this->patients->findByPersonalCode($personalCode, $requestorId);
        $found = $this->client->get('/Order?subject='.rawurlencode($patient['id']).'&type=1&_count=20', $requestorId);

        if (! $found->successful()) {
            throw new EspbiException($found, 'Siuntimų nuskaityti nepavyko. '.$found->failureText());
        }

        $rows = [];

        foreach ($this->orders($found->body, $requestorId) as $order) {
            $status = $this->status($order['ref'], $requestorId);

            if (! $this->open($status, $order['date'])) {
                continue;
            }

            $rows[] = $order + [
                'status' => $status,
                'label' => $this->label($order['date'], $order['target'], $status),
            ];
        }

        usort($rows, fn (array $left, array $right): int => strcmp($right['date'], $left['date']));

        return $rows;
    }

    /**
     * @return list<array{ref: string, date: string, target: string}>
     */
    private function orders(string $xml, string $requestorId): array
    {
        if (preg_match_all('#<entry\b[^>]*>(.*?)</entry>#s', $xml, $entries) > 0) {
            $rows = [];

            foreach ($entries[1] as $entry) {
                if (! str_contains($entry, '<Order')) {
                    continue;
                }

                $rows[] = $this->read($entry);
            }

            if ($rows !== []) {
                return array_slice($rows, 0, 20);
            }
        }

        $rows = [];

        foreach (array_slice(EspbiXml::resourceIds($xml, 'Order'), 0, 20) as $id) {
            $one = $this->client->get('/Order/'.$id, $requestorId);

            if (! $one->successful()) {
                continue;
            }

            $rows[] = $this->read($one->body, 'Order/'.$id);
        }

        return $rows;
    }

    /**
     * @return array{ref: string, date: string, target: string}
     */
    private function read(string $xml, string $fallback = ''): array
    {
        $ref = $fallback;

        if (preg_match('#Order/\d+(?:/_history/\d+)?#', $xml, $match) === 1) {
            $ref = $match[0];
        }

        $date = '';

        if (preg_match('#<date value="(\d{4}-\d{2}-\d{2})#', $xml, $match) === 1) {
            $date = $match[1];
        }

        $target = '';

        if (preg_match('#targetQualification.*?<display value="([^"]*)"#s', $xml, $match) === 1) {
            $target = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return [
            'ref' => $ref,
            'date' => $date,
            'target' => trim($target),
        ];
    }

    private function status(string $ref, string $requestorId): string
    {
        $id = '';

        if (preg_match('#Order/(\d+)#', $ref, $match) === 1) {
            $id = $match[1];
        }

        if ($id === '') {
            return '';
        }

        $found = $this->client->get('/OrderResponse?request='.rawurlencode('Order/'.$id).'&_count=5', $requestorId);

        if (! $found->successful() || preg_match_all('#<OrderResponse\b[^>]*>(.*?)</OrderResponse>#s', $found->body, $responses) < 1) {
            return '';
        }

        $codes = [];

        foreach ($responses[1] as $response) {
            if (preg_match('#<code value="([^"]+)"#', $response, $match) === 1) {
                $codes[] = $match[1];
            }
        }

        foreach (['complete', 'cancelled', 'aborted', 'error'] as $closed) {
            if (in_array($closed, $codes, true)) {
                return $closed;
            }
        }

        return $codes[0] ?? '';
    }

    private function open(string $status, string $date): bool
    {
        if (in_array($status, ['complete', 'cancelled', 'aborted', 'error'], true)) {
            return false;
        }

        if ($date !== '' && $date < now()->subDays(self::VALID_DAYS)->toDateString()) {
            return false;
        }

        return true;
    }

    private function label(string $date, string $target, string $status): string
    {
        $state = match ($status) {
            '', 'pending' => 'laukia',
            'accepted' => 'priimtas',
            default => $status,
        };

        return implode(' · ', array_values(array_filter([$date, $target, $state])));
    }
}
