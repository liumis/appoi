<?php

namespace App\Services\Espbi;

use App\Models\Log;
use App\Models\User;
use App\Models\Visit;
use App\Services\ActivityLogger;
use RuntimeException;
use Throwable;

class PreviewEncounter
{
    public function __construct(private readonly EspbiClient $client) {}

    public function show(Visit $visit): string
    {
        $visit->refresh();
        $visit->loadMissing('doctor');
        $reference = trim((string) $visit->espbi_encounter_ref);
        $identifier = self::identifier($reference);
        $requestorId = trim((string) $visit->doctor?->espbi_practitioner_id);
        app(EspbiLogContext::class)->forVisit($visit, null);
        $context = [
            'visit_id' => $visit->id,
            'encounter' => $reference,
            'espbi_id' => $identifier,
        ];

        try {
            if ($visit->espbi_arrived_at === null || $identifier === '') {
                throw new RuntimeException('Atvykimo ESPBI nėra.');
            }

            if (! preg_match('/^\d+$/', $requestorId)) {
                throw new RuntimeException('Gydytojas neturi ESPBI specialisto numerio.');
            }

            $response = $this->client->get('/Encounter/'.$identifier, $requestorId);

            if (! $response->successful()) {
                throw new RuntimeException('Duomenų gauti nepavyko. HTTP '.$response->code.'.');
            }

            $text = self::text($response->body);
            $this->log(true, $context);

            return $text !== '' ? $text : 'ESPBI atvykime duomenų nėra.';
        } catch (Throwable $exception) {
            $message = $this->errorText($exception);
            $this->log(false, $context + ['error' => $message]);

            throw new RuntimeException($message, 0, $exception);
        }
    }

    public static function text(string $xml): string
    {
        $lines = [];

        if (preg_match('/<status value="([^"]+)"/', $xml, $match)) {
            $lines[] = 'Būsena: '.self::status($match[1]);
        }

        if (preg_match('/<class value="([^"]+)"/', $xml, $match)) {
            $lines[] = 'Klasė: '.(ArrivalService::EVENT_CLASSES[$match[1]] ?? $match[1]);
        }

        if (preg_match('/<period>\s*<start value="([^"]+)"/s', $xml, $match)) {
            $lines[] = 'Pradžia: '.self::moment($match[1]);
        }

        if (preg_match('/encounter#serviceType".*?<display value="([^"]+)"/s', $xml, $match)) {
            $lines[] = 'Pagalbos tipas: '.self::plain($match[1]);
        }

        if (preg_match('/<type>.*?<display value="([^"]+)"/s', $xml, $match)) {
            $lines[] = 'Tipas: '.self::plain($match[1]);
        }

        return implode("\n", $lines);
    }

    public static function identifier(string $reference): string
    {
        if (preg_match('#Encounter/(\d+)#', $reference, $match)) {
            return $match[1];
        }

        return '';
    }

    private static function status(string $value): string
    {
        return match ($value) {
            'planned' => 'Planuojamas',
            'in progress' => 'Vyksta',
            'onleave' => 'Laikinai išvykęs',
            'finished' => 'Baigtas',
            'cancelled' => 'Atšauktas',
            default => $value,
        };
    }

    private static function moment(string $value): string
    {
        $time = strtotime($value);

        if ($time === false) {
            return $value;
        }

        return date('Y-m-d H:i', $time);
    }

    private static function plain(string $value): string
    {
        return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function log(bool $success, array $context): void
    {
        $user = auth()->user();

        ActivityLogger::record(
            action: Log::ACTION_ESVEIKATA_ENCOUNTER_GET,
            success: $success,
            username: $user instanceof User ? $user->email : null,
            userId: $user?->getAuthIdentifier(),
            context: app(EspbiLogContext::class)->merge($context),
        );
    }

    private function errorText(Throwable $exception): string
    {
        if ($exception instanceof EspbiException && $exception->response->code > 0) {
            return 'Duomenų gauti nepavyko. HTTP '.$exception->response->code.'.';
        }

        $previous = $exception->getPrevious();

        if ($previous instanceof EspbiException && $previous->response->code > 0) {
            return 'Duomenų gauti nepavyko. HTTP '.$previous->response->code.'.';
        }

        return $exception->getMessage();
    }
}
