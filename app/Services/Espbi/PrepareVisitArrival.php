<?php

namespace App\Services\Espbi;

use App\Models\Visit;

class PrepareVisitArrival
{
    /**
     * @var list<string>
     */
    public const COLUMNS = [
        'arrival_prepared_at',
        'arrival_help_type',
        'arrival_event_class',
        'arrival_encounter_type',
        'arrival_service_reason',
        'arrival_order_ref',
    ];

    /**
     * Formos laukas => vizito stulpelis.
     *
     * @var array<string, string>
     */
    public const FIELDS = [
        'help_type' => 'arrival_help_type',
        'event_class' => 'arrival_event_class',
        'encounter_type' => 'arrival_encounter_type',
        'service_reason' => 'arrival_service_reason',
        'espbi_referral_id' => 'arrival_order_ref',
    ];

    /**
     * Išsaugo atvykimo pasirinkimus vietoje. Į ESPBI nesiunčia.
     *
     * @param  array<string, mixed>  $state
     */
    public function storeChoices(Visit $visit, array $state): void
    {
        $visit->refresh();

        if (! $visit->doctorUsesEspbi() || $visit->espbi_arrived_at !== null) {
            return;
        }

        $visit->forceFill($this->choices($visit, $state))->save();
    }

    /**
     * Paruošia atvykimą eilei, kai išsaugomas aprašymas ar diagnozė.
     *
     * @param  array<string, mixed>  $state
     */
    public function afterClinicalSave(Visit $visit, array $state): void
    {
        $visit->refresh();

        if (! $visit->doctorUsesEspbi() || $visit->espbi_arrived_at !== null || ! $this->clinicalStarted($visit)) {
            return;
        }

        $this->prepare($visit, $state);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public function prepare(Visit $visit, array $state = []): void
    {
        $visit->refresh();

        if (! $visit->doctorUsesEspbi() || $visit->espbi_arrived_at !== null) {
            return;
        }

        $visit->forceFill([
            ...$this->choices($visit, $state),
            'arrival_prepared_at' => $visit->arrival_prepared_at ?? now(),
        ])->save();
    }

    public function discard(Visit $visit): void
    {
        if ($visit->espbi_arrived_at !== null) {
            return;
        }

        $visit->forceFill(array_fill_keys(self::COLUMNS, null))->save();
    }

    public function clinicalStarted(Visit $visit): bool
    {
        if (EspbiDocuments::hasContent($visit, 'e025')) {
            return true;
        }

        foreach (EspbiDocuments::columns('diagnosis') as $column) {
            if ($column === 'diagnosis_date') {
                continue;
            }

            if (filled($visit->getAttribute($column))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public static function formState(Visit $visit): array
    {
        $state = [
            'arrival_prepared_at' => $visit->arrival_prepared_at?->format('Y-m-d H:i:s'),
        ];

        foreach (self::FIELDS as $field => $column) {
            $state[$field] = $visit->getAttribute($column);
        }

        if (blank($state['help_type'])) {
            $state['help_type'] = ArrivalService::DENTAL_HELP_TYPE;
        }

        if (blank($state['event_class'])) {
            $state['event_class'] = ArrivalService::DENTAL_EVENT_CLASS;
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, string|null>
     */
    private function choices(Visit $visit, array $state): array
    {
        $helpType = $this->value($state, 'help_type', $visit->arrival_help_type, ArrivalService::DENTAL_HELP_TYPE);
        $eventClass = $this->value($state, 'event_class', $visit->arrival_event_class, ArrivalService::DENTAL_EVENT_CLASS);
        $encounterType = $this->value($state, 'encounter_type', $visit->arrival_encounter_type, '');
        $serviceReason = $this->value($state, 'service_reason', $visit->arrival_service_reason, '');
        $orderRef = $encounterType === 'by_order'
            ? $this->value($state, 'espbi_referral_id', $visit->arrival_order_ref, '')
            : '';

        return [
            'arrival_help_type' => $helpType,
            'arrival_event_class' => $eventClass,
            'arrival_encounter_type' => $encounterType !== '' ? $encounterType : null,
            'arrival_service_reason' => $serviceReason !== '' ? $serviceReason : null,
            'arrival_order_ref' => $orderRef !== '' ? $orderRef : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function value(array $state, string $field, mixed $saved, string $fallback): string
    {
        if (array_key_exists($field, $state) && $state[$field] !== null) {
            return trim((string) $state[$field]);
        }

        $saved = trim((string) $saved);

        return $saved !== '' ? $saved : $fallback;
    }
}
