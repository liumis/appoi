<?php

namespace App\Services\Espbi;

use App\Models\Visit;

/**
 * Vienos užklausos ESPBI žurnalo kontekstas.
 * Jį mato visi tos pačios užklausos klientai, taip pat ir vidiniai skaitymai.
 * Asmens kodas ir dokumento tekstas čia nepatenka.
 */
class EspbiLogContext
{
    public ?int $visitId = null;

    public ?int $customerId = null;

    public ?string $patient = null;

    /**
     * @var list<string>|null
     */
    public ?array $documents = null;

    public function forVisit(Visit $visit, string|array|null $documents = null): void
    {
        $visit->loadMissing('customer');
        $this->visitId = $visit->id;
        $this->customerId = $visit->customer_id;
        $name = trim((string) $visit->customer?->displayName());
        $this->patient = $name !== '' ? $name : null;

        if ($documents === null) {
            return;
        }

        $codes = is_array($documents) ? $documents : [$documents];
        $this->documents = array_values(array_filter($codes, fn (mixed $code): bool => is_string($code) && $code !== ''));
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function merge(array $context): array
    {
        $base = array_filter([
            'visit_id' => $this->visitId,
            'customer_id' => $this->customerId,
            'patient' => $this->patient,
        ], fn (mixed $value): bool => $value !== null && $value !== '');

        if ($this->documents !== null && $this->documents !== [] && ! array_key_exists('document', $context) && ! array_key_exists('documents', $context)) {
            $base['documents'] = $this->documents;
        }

        return array_merge($base, $context);
    }

    /**
     * @return array{action: string, success: bool, context: array<string, mixed>}
     */
    public function call(string $method, string $path, int $code): array
    {
        $target = self::target($path);
        $write = strtoupper($method) !== 'GET' || in_array($target['operation'], ['sign', 'confirm'], true);

        return [
            'action' => ($write ? 'esveikata_send_' : 'esveikata_get_').$target['slug'],
            'success' => in_array($code, [200, 201, 204, 302, 303], true),
            'context' => $this->merge(array_filter([
                'resource' => $target['slug'],
                'espbi_id' => $target['id'],
                'http' => $code > 0 ? $code : null,
            ], fn (mixed $value): bool => $value !== null && $value !== '')),
        ];
    }

    /**
     * Kelias be užklausos eilutės, kad asmens kodas ir grįžimo adresas nepatektų į žurnalą.
     *
     * @return array{slug: string, id: ?string, operation: ?string}
     */
    public static function target(string $path): array
    {
        $query = parse_url($path, PHP_URL_QUERY);
        $onlyPath = parse_url($path, PHP_URL_PATH);
        $path = trim(is_string($onlyPath) && $onlyPath !== '' ? $onlyPath : (strtok($path, '?') ?: ''), '/');
        $parts = $path === '' ? [] : explode('/', $path);
        $resource = $parts[0] ?? 'uzklausa';
        $id = null;
        $operation = null;

        if (strcasecmp($resource, 'documents') === 0) {
            $second = $parts[1] ?? '';

            if (preg_match('/^\d+$/', $second) === 1) {
                $id = $second;
                $operation = strtolower($parts[2] ?? 'document');
            } else {
                $operation = strtolower($second !== '' ? $second : 'document');
            }

            $slug = match ($operation) {
                'sign' => 'document-sign',
                'confirm' => 'document-confirm',
                'pdf' => 'document-pdf',
                default => 'document',
            };

            return ['slug' => $slug, 'id' => $id ?? self::queryId(is_string($query) ? $query : null), 'operation' => $operation];
        }

        if (isset($parts[1]) && preg_match('/^\d+$/', $parts[1]) === 1) {
            $id = $parts[1];
        }

        if (isset($parts[2]) && preg_match('/^\d+$/', $parts[2]) !== 1) {
            $operation = ltrim($parts[2], '$');
        }

        return [
            'slug' => strtolower($resource !== '' ? $resource : 'uzklausa'),
            'id' => $id ?? self::queryId(is_string($query) ? $query : null),
            'operation' => $operation,
        ];
    }

    private static function queryId(?string $query): ?string
    {
        if ($query === null || $query === '') {
            return null;
        }

        parse_str($query, $params);
        $id = $params['id'] ?? null;

        if (! is_scalar($id) || preg_match('/^\d+$/', (string) $id) !== 1) {
            return null;
        }

        return (string) $id;
    }
}
