<?php

namespace App\Services;

use App\Models\Visit;
use InvalidArgumentException;

class FirstVisitMarker
{
    /**
     * @param  list<int>  $ids
     */
    public function encode(array $ids): string
    {
        $json = json_encode(array_values($ids));

        return rtrim(strtr(base64_encode(gzencode($json === false ? '[]' : $json, 9)), '+/', '-_'), '=');
    }

    /**
     * @return list<int>
     */
    public function decode(string $payload): array
    {
        $payload = trim($payload);
        $decoded = base64_decode(strtr($payload, '-_', '+/'), true);
        $json = is_string($decoded) ? @gzdecode($decoded) : false;
        $ids = is_string($json) ? json_decode($json, true) : null;

        if (! is_array($ids)) {
            throw new InvalidArgumentException('Pirminių vizitų paketas neįskaitomas.');
        }

        return array_values(array_filter(array_map('intval', $ids)));
    }

    /**
     * @param  list<int>  $ids
     */
    public function mark(array $ids): int
    {
        $updated = 0;

        foreach (array_chunk($ids, 500) as $chunk) {
            $updated += Visit::query()
                ->whereKey($chunk)
                ->where('is_first_visit', false)
                ->update(['is_first_visit' => true]);
        }

        return $updated;
    }
}
