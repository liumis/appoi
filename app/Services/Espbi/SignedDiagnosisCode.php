<?php

namespace App\Services\Espbi;

use App\Models\Visit;

/**
 * Receptui reikia TLK kodo. Pasirašius diagnozę vietinis kodas ištrinamas,
 * todėl jis nuskaitomas iš ESPBI dokumento ir atgal neįrašomas.
 */
class SignedDiagnosisCode
{
    /** @var \WeakMap<Visit, string> */
    private static \WeakMap $cached;

    public function __construct(
        private readonly PreviewSignedDocument $documents,
        private readonly EspbiCatalog $catalog,
    ) {
        self::$cached ??= new \WeakMap;
    }

    public function forPrescription(Visit $visit): string
    {
        $local = trim((string) $visit->diagnosis_code);

        if (isset($this->catalog->diagnosisCodes()[$local])) {
            return $local;
        }

        if (! EspbiDocuments::isSigned($visit, 'diagnosis')) {
            return '';
        }

        if (isset(self::$cached[$visit])) {
            return self::$cached[$visit];
        }

        $code = CompositionPreview::diagnosisCode($this->documents->document($visit, 'diagnosis'));
        $code = isset($this->catalog->diagnosisCodes()[$code]) ? $code : '';
        self::$cached[$visit] = $code;

        return $code;
    }
}
