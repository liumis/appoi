<?php

namespace App\Filament\Forms;

use App\Models\CompanySetting;
use App\Models\Visit;
use App\Services\Espbi\EspbiDocuments;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;

class EspbiVisit
{
    /**
     * @param  array<int, mixed>  $fields
     */
    public static function wrap(array $fields): Tabs
    {
        $tabs = [
            Tab::make('Vizitas')
                ->schema($fields)
                ->columns(2),
        ];

        if (CompanySetting::espbiEnabled()) {
            $tabs[] = self::forEspbiDoctor(self::espbi(Tab::make('Atvykimas')->schema(EspbiArrival::fields()), 'arrival'));
            $tabs[] = self::forEspbiDoctor(self::espbi(Tab::make('Aprašymas')->schema(EspbiE025::fields())->columns(2), 'e025'));
            $tabs[] = self::forEspbiDoctor(self::espbi(Tab::make('Diagnozė')->schema(EspbiDiagnosis::fields())->columns(2), 'diagnosis'));
            $tabs[] = self::forEspbiDoctor(self::espbi(Tab::make('Siuntimas')->schema(EspbiReferral::fields())->columns(2), 'referral'));
            $tabs[] = self::forEspbiDoctor(self::espbi(Tab::make('Receptas')->schema(EspbiPrescription::fields())->columns(2), 'prescription'));
            $tabs[] = self::forEspbiDoctor(self::signing(Tab::make('Pasirašymas')->schema(EspbiSigning::fields())));
        }

        $tabs[] = self::whenVisitExists(VisitServices::tab());
        $tabs[] = PatientReminder::tab();
        $tabs[] = DentalCertificate::tab()->visible(
            fn (?Visit $record): bool => DentalCertificate::appliesTo($record),
        );

        return Tabs::make('Vizitas')
            ->tabs($tabs)
            ->contained()
            ->columnSpanFull();
    }

    private static function espbi(Tab $tab, string $document): Tab
    {
        return self::whenVisitExists($tab)->extraAttributes(function (?Visit $record) use ($document): array {
            if ($document === 'arrival') {
                if (filled($record?->espbi_arrived_at)) {
                    return ['data-espbi' => 'true', 'data-espbi-done' => 'true'];
                }

                if (filled($record?->arrival_prepared_at)) {
                    return ['data-espbi' => 'true', 'data-espbi-ready' => 'true'];
                }

                return ['data-espbi' => 'true'];
            }

            if (EspbiDocuments::isSigned($record, $document)) {
                return ['data-espbi' => 'true', 'data-espbi-done' => 'true'];
            }

            if (EspbiDocuments::hasContent($record, $document)) {
                return ['data-espbi' => 'true', 'data-espbi-ready' => 'true'];
            }

            return ['data-espbi' => 'true'];
        });
    }

    private static function signing(Tab $tab): Tab
    {
        return self::whenVisitExists($tab)
            ->badge(function (?Visit $record): ?int {
                $unsigned = count(EspbiDocuments::options($record)) + count(EspbiDocuments::elsewhere($record));

                return $unsigned > 0 ? $unsigned : null;
            })
            ->extraAttributes(function (?Visit $record): array {
                if (EspbiDocuments::options($record) !== [] || EspbiDocuments::elsewhere($record) !== []) {
                    return ['data-sign' => 'pending'];
                }

                foreach (array_keys(EspbiDocuments::LABELS) as $document) {
                    if (EspbiDocuments::isSigned($record, $document)) {
                        return ['data-sign' => 'done'];
                    }
                }

                return ['data-sign' => 'true'];
            });
    }

    private static function whenVisitExists(Tab $tab): Tab
    {
        return $tab->visible(fn (?Visit $record): bool => (bool) $record?->exists);
    }

    private static function forEspbiDoctor(Tab $tab): Tab
    {
        return $tab->visible(fn (?Visit $record): bool => (bool) $record?->exists && $record->doctorUsesEspbi());
    }
}
