<?php

namespace App\Services\Espbi;

use App\Models\Log;
use App\Models\User;
use App\Models\Visit;
use App\Services\ActivityLogger;
use RuntimeException;
use Throwable;

class PreviewSignedDocument
{
    public function __construct(private readonly EspbiClient $client) {}

    public function show(Visit $visit, string $document): string
    {
        $text = CompositionPreview::text($this->document($visit, $document), $document);

        return $text !== '' ? $text : 'ESPBI dokumente teksto nėra.';
    }

    public function document(Visit $visit, string $document): string
    {
        if (! array_key_exists($document, EspbiDocuments::LABELS) || ! EspbiDocuments::isSigned($visit, $document)) {
            throw new RuntimeException('ESPBI numerio nėra.');
        }

        $identifier = trim((string) $visit->getAttribute($document.'_espbi_id'));
        $visit->loadMissing('doctor');
        $requestorId = trim((string) $visit->doctor?->espbi_practitioner_id);
        app(EspbiLogContext::class)->forVisit($visit, $document);
        $context = [
            'visit_id' => $visit->id,
            'document' => $document,
            'espbi_id' => $identifier,
        ];

        if (! preg_match('/^\d+$/', $identifier)) {
            $this->log(false, $context + ['error' => 'ESPBI numerio nėra.']);

            throw new RuntimeException('ESPBI numerio nėra.');
        }

        if (! preg_match('/^\d+$/', $requestorId)) {
            $this->log(false, $context + ['error' => 'Gydytojas neturi ESPBI specialisto numerio.']);

            throw new RuntimeException('Gydytojas neturi ESPBI specialisto numerio.');
        }

        try {
            $response = $this->client->get('/Composition/'.$identifier.'/$document', $requestorId);

            if (! $response->successful()) {
                $response = $this->client->get('/Composition/'.$identifier, $requestorId);
            }

            if (! $response->successful()) {
                throw new RuntimeException('Duomenų gauti nepavyko. HTTP '.$response->code.'.');
            }

            $xml = $this->withParts($response->body, $requestorId);
            $this->log(true, $context);

            return $xml;
        } catch (Throwable $exception) {
            $this->log(false, $context + ['error' => $this->errorText($exception)]);

            throw $exception;
        }
    }

    /**
     * Aprašymas saugo tik nuorodas. Tekstas yra Observation, diagnozė — List ir Condition.
     */
    private function withParts(string $xml, string $requestorId): string
    {
        if (preg_match('#<(?:Observation|Condition)\b#', $xml) === 1) {
            return $xml;
        }

        $pending = $this->references($xml);
        $seen = [];
        $loaded = 0;

        while ($pending !== [] && $loaded < 15) {
            $path = array_shift($pending);

            if (isset($seen[$path])) {
                continue;
            }

            $seen[$path] = true;
            $loaded++;
            $part = $this->client->get($path, $requestorId);

            if (! $part->successful()) {
                continue;
            }

            $xml .= "\n".$part->body;

            foreach ($this->references($part->body) as $nested) {
                if (! isset($seen[$nested])) {
                    $pending[] = $nested;
                }
            }
        }

        return $xml;
    }

    /**
     * @return list<string>
     */
    private function references(string $xml): array
    {
        if (preg_match_all('#<reference value="((?:Observation|List|Condition)/\d+(?:/_history/\d+)?)"#', $xml, $match) < 1) {
            return [];
        }

        return array_values(array_unique($match[1]));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function log(bool $success, array $context): void
    {
        $user = auth()->user();

        ActivityLogger::record(
            action: Log::ACTION_ESVEIKATA_DOCUMENT_GET,
            success: $success,
            username: $user instanceof User ? $user->email : null,
            userId: $user?->getAuthIdentifier(),
            context: app(EspbiLogContext::class)->merge($context),
        );
    }

    private function errorText(Throwable $exception): string
    {
        if ($exception instanceof EspbiException && $exception->response->code > 0) {
            return 'ESPBI užklausa nepavyko. HTTP '.$exception->response->code.'.';
        }

        return $exception->getMessage();
    }
}
