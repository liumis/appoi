<?php

declare(strict_types=1);

namespace App\Services\Espbi;

/**
 * Vienos rašymo operacijos dalyviai su istorijos nuorodomis.
 * ESPBI kuriant dokumentą reikalauja ne pliko resurso numerio, o versijos nuorodos.
 */
class ClinicalContext
{
    public function __construct(
        public readonly string $patientId,
        public readonly string $patientRef,
        public readonly string $practitionerRef,
        public readonly string $organizationRef,
        public readonly string $qualificationCode,
        public readonly string $qualificationName,
        public readonly string $encounterRef,
        public readonly string $conditionRef,
    ) {
    }
}
