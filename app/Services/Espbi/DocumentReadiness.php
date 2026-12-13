<?php

namespace App\Services\Espbi;

use App\Models\Prescription;
use App\Models\Visit;
use Throwable;

/**
 * Ar eilutės dokumentą galima pasirašyti tomis pačiomis taisyklėmis kaip ir siuntimą į ESPBI.
 * Aprašymas ir diagnozė tikrinami kartu, nes pasirašomi vienu paketu.
 */
class DocumentReadiness
{
    public static function ready(Visit $visit, string $document): bool
    {
        return self::missing($visit, $document) === [];
    }

    public static function hint(Visit $visit, string $document): ?string
    {
        $missing = self::missing($visit, $document);

        return $missing === [] ? null : 'Trūksta: '.implode(', ', $missing).'.';
    }

    /**
     * @return list<string>
     */
    public static function missing(Visit $visit, string $document): array
    {
        $catalog = new EspbiCatalog;

        return match ($document) {
            'e025', 'diagnosis' => self::packageMissing($visit, $catalog),
            'referral' => self::referralMissing($visit, $catalog),
            'prescription' => self::prescriptionMissing($visit, $catalog),
            default => ['dokumento'],
        };
    }

    /**
     * @return list<string>
     */
    private static function packageMissing(Visit $visit, EspbiCatalog $catalog): array
    {
        $missing = [];

        foreach ([
            'complaint' => 'nusiskundimų',
            'anamnesis' => 'anamnezės',
            'objective' => 'būklės įvertinimo',
            'treatment' => 'taikyto gydymo',
            'recommendations' => 'rekomendacijų',
        ] as $field => $label) {
            if (self::packageText($visit, $field) === '') {
                $missing[] = $label;
            }
        }

        $code = trim((string) $visit->diagnosis_code);
        $type = trim((string) $visit->diagnosis_type);
        $status = trim((string) $visit->diagnosis_status);
        $verification = trim((string) $visit->diagnosis_verification) ?: 'confirmed';
        $severity = trim((string) $visit->diagnosis_severity);
        $circumstances = trim((string) $visit->diagnosis_circumstances);

        if (! isset($catalog->diagnosisCodes()[$code])) {
            $missing[] = 'TLK kodo';
        }

        if (! isset($catalog->diagnosisTypes()[$type])) {
            $missing[] = 'diagnozės tipo';
        }

        if (! isset($catalog->clinicalStatuses()[$status])) {
            $missing[] = 'diagnozės būsenos';
        }

        if (! isset($catalog->verificationStatuses()[$verification])) {
            $missing[] = 'patikrinimo';
        }

        if ($severity !== '' && ! isset($catalog->severities()[$severity])) {
            $missing[] = 'sunkumo';
        }

        if (in_array($status, $catalog->closedStatuses(), true) && $circumstances === '') {
            $missing[] = 'sprendimo aplinkybių';
        }

        return $missing;
    }

    private static function packageText(Visit $visit, string $field): string
    {
        $fromDescription = trim((string) $visit->getAttribute('e025_'.$field));

        if ($fromDescription !== '') {
            return $fromDescription;
        }

        return trim((string) $visit->getAttribute('diagnosis_'.$field));
    }

    /**
     * @return list<string>
     */
    private static function referralMissing(Visit $visit, EspbiCatalog $catalog): array
    {
        $missing = [];
        $type = trim((string) $visit->diagnosis_type) ?: 'primary';

        if (! isset($catalog->referralTypes()[(string) $visit->referral_type])) {
            $missing[] = 'kvalifikacijos';
        }

        if (! isset($catalog->diagnosisTypes()[$type])) {
            $missing[] = 'diagnozės tipo';
        }

        foreach ([
            'referral_note' => 'siuntimo aprašymo',
            'referral_complaint' => 'nusiskundimų',
            'referral_anamnesis' => 'anamnezės',
            'referral_objective' => 'būklės įvertinimo',
            'referral_treatment' => 'taikyto gydymo',
        ] as $column => $label) {
            if (trim((string) $visit->getAttribute($column)) === '') {
                $missing[] = $label;
            }
        }

        return $missing;
    }

    /**
     * @return list<string>
     */
    private static function prescriptionMissing(Visit $visit, EspbiCatalog $catalog): array
    {
        $missing = [];
        $type = trim((string) $visit->prescription_type);
        $types = $catalog->prescriptionTypes();

        if (! isset($types[$type])) {
            $missing[] = 'recepto tipo';
        } elseif ($type === 'va' && ! self::registeredMedicine($visit)) {
            $missing[] = 'vaistų registro produkto';
        } elseif (! $types[$type]['usable']) {
            $missing[] = 'vaistų registro produkto';
        }

        $code = '';

        try {
            $code = app(SignedDiagnosisCode::class)->forPrescription($visit);
        } catch (Throwable) {
            $code = '';
        }

        if (! isset($catalog->diagnosisCodes()[$code])) {
            $missing[] = 'TLK kodo';
        }

        if (trim((string) $visit->prescription_name) === '') {
            $missing[] = 'pavadinimo';
        }

        if (trim((string) $visit->prescription_dosage) === '') {
            $missing[] = 'vartojimo nurodymo';
        }

        return $missing;
    }

    private static function registeredMedicine(Visit $visit): bool
    {
        $id = trim((string) $visit->prescription_product_id);

        if (preg_match('/^\d+$/', $id) !== 1) {
            return false;
        }

        return Prescription::query()->where('external_id', $id)->exists();
    }
}
