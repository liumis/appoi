<?php

namespace App\Services\Espbi;

use App\Models\Log;
use App\Models\User;
use App\Models\Visit;
use App\Services\ActivityLogger;
use RuntimeException;
use Throwable;

class CreateVisitArrival
{
    public function __construct(
        private readonly ArrivalService $arrivals,
        private readonly DoctorArrivalAuth $auth,
    ) {}

    /**
     * @return array{help_type: string, event_class: string, encounter_type: string, service_reason: string, order_ref: string}
     */
    public static function choices(Visit $visit): array
    {
        return [
            'help_type' => (string) ($visit->arrival_help_type ?: ArrivalService::DENTAL_HELP_TYPE),
            'event_class' => (string) ($visit->arrival_event_class ?: ArrivalService::DENTAL_EVENT_CLASS),
            'encounter_type' => (string) $visit->arrival_encounter_type,
            'service_reason' => (string) $visit->arrival_service_reason,
            'order_ref' => (string) $visit->arrival_order_ref,
        ];
    }

    /**
     * @param  array{help_type?: string|null, event_class?: string|null, encounter_type?: string|null, service_reason?: string|null, order_ref?: string|null}  $choices
     */
    public function create(Visit $visit, array $choices, string $personalCode = ''): Visit
    {
        $helpType = (string) ($choices['help_type'] ?? ArrivalService::DENTAL_HELP_TYPE);
        $eventClass = (string) ($choices['event_class'] ?? ArrivalService::DENTAL_EVENT_CLASS);
        $encounterType = (string) ($choices['encounter_type'] ?? '');
        $serviceReason = (string) ($choices['service_reason'] ?? '');
        $orderRef = $encounterType === 'by_order' ? (string) ($choices['order_ref'] ?? '') : '';
        app(EspbiLogContext::class)->forVisit($visit, null);
        $context = [
            'visit_id' => $visit->id,
            'customer_id' => $visit->customer_id,
            'doctor_id' => $visit->doctor_id,
            'help_type' => $helpType,
            'event_class' => $eventClass,
            'encounter_type' => $encounterType,
            'service_reason' => $serviceReason,
            'order_ref' => $orderRef,
        ];

        try {
            $visit->refresh();

            if ($visit->espbi_arrived_at !== null) {
                throw new RuntimeException('Atvykimas jau sukurtas.');
            }

            $visit->unsetRelation('doctor');
            $visit->load('doctor');

            if (! $visit->doctorUsesEspbi()) {
                throw new RuntimeException('Šiam gydytojui ESPBI išjungta.');
            }
            $digits = preg_replace('/\D+/', '', $personalCode) ?? '';
            $personalCode = preg_match('/^\d{11}$/', $digits) === 1 ? $digits : '';
            $requestorId = trim((string) $visit->doctor?->espbi_practitioner_id);
            $missing = [];

            if ($personalCode === '') {
                $missing[] = 'Įveskite asmens kodą.';
            }

            if (! preg_match('/^\d+$/', $requestorId)) {
                $missing[] = 'Gydytojas neturi ESPBI specialisto numerio.';
            }

            if ($missing !== []) {
                throw new RuntimeException(implode(' ', $missing));
            }

            $doctor = $visit->doctor;

            if (! $doctor instanceof User) {
                throw new RuntimeException('Gydytojas neturi ESPBI specialisto numerio.');
            }

            $this->auth->assertConfirmed($doctor);

            $response = $this->arrivals->create(
                $personalCode,
                $requestorId,
                $helpType,
                $eventClass,
                $encounterType,
                $serviceReason,
                $orderRef,
            );
            $reference = $response->created('Encounter');

            if (! $response->successful(200, 201) || $reference === '') {
                throw new RuntimeException($response->failureText());
            }

            $visit->forceFill([
                'espbi_arrived_at' => now(),
                'espbi_encounter_ref' => $reference,
                ...array_fill_keys(PrepareVisitArrival::COLUMNS, null),
            ])->save();

            $this->log(true, $context + ['encounter' => $reference]);
        } catch (Throwable $exception) {
            $this->log(false, $context + ['error' => $exception->getMessage()]);

            throw $exception;
        }

        return $visit;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function log(bool $success, array $context): void
    {
        $user = auth()->user();

        ActivityLogger::record(
            action: Log::ACTION_ESVEIKATA_ARRIVAL_CREATE,
            success: $success,
            username: $user instanceof User ? $user->email : null,
            userId: $user?->getAuthIdentifier(),
            context: app(EspbiLogContext::class)->merge($context),
        );
    }
}
