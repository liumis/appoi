<?php

namespace App\Services\Espbi;

use App\Filament\Forms\EspbiDiagnosis;
use App\Filament\Forms\EspbiReferral;
use App\Models\Visit;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\VerticalAlignment;
use Illuminate\Support\Str;
use Throwable;

class EspbiDocuments
{
    /**
     * Aprašymas ir diagnozė ESPBI yra vienas dokumentas.
     *
     * @var list<string>
     */
    public const PACKAGE = ['e025', 'diagnosis'];

    /**
     * Datos stulpelių negalima lyginti su tuščia eilute, MySQL tokią užklausą atmeta.
     *
     * @var list<string>
     */
    public const DATE_COLUMNS = ['diagnosis_date'];

    /**
     * @var array<string, string>
     */
    public const LABELS = [
        'e025' => 'Aprašymas',
        'diagnosis' => 'Diagnozė',
        'referral' => 'Siuntimas',
        'prescription' => 'Receptas',
    ];

    /**
     * @return list<string>
     */
    public static function columns(string $document): array
    {
        return match ($document) {
            'e025' => [
                'e025_complaint',
                'e025_anamnesis',
                'e025_objective',
                'e025_plan',
                'e025_tests',
                'e025_treatment',
                'e025_recommendations',
                'e025_remarks',
            ],
            'diagnosis' => [
                'diagnosis_code',
                'diagnosis_type',
                'diagnosis_status',
                'diagnosis_verification',
                'diagnosis_severity',
                'diagnosis_date',
                'diagnosis_notes',
                'diagnosis_circumstances',
                'diagnosis_complaint',
                'diagnosis_anamnesis',
                'diagnosis_objective',
                'diagnosis_treatment',
                'diagnosis_recommendations',
            ],
            'referral' => [
                'referral_type',
                'referral_note',
                'referral_complaint',
                'referral_anamnesis',
                'referral_objective',
                'referral_treatment',
            ],
            'prescription' => [
                'prescription_type',
                'prescription_product_id',
                'prescription_name',
                'prescription_substance',
                'prescription_strength',
                'prescription_form',
                'prescription_making',
                'prescription_dosage',
            ],
            default => [],
        };
    }

    public static function isSigned(?Visit $visit, string $document): bool
    {
        if ($visit === null) {
            return false;
        }

        return $visit->getAttribute($document.'_signed_at') !== null;
    }

    public static function hasContent(?Visit $visit, string $document): bool
    {
        if ($visit === null) {
            return false;
        }

        foreach (self::columns($document) as $column) {
            if (filled($visit->getAttribute($column))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $documents
     */
    public static function discard(Visit $visit, array $documents): void
    {
        $selected = array_values(array_intersect(array_keys(self::LABELS), $documents));

        if (array_intersect($selected, self::PACKAGE) !== []) {
            $selected = array_values(array_unique([...$selected, ...self::PACKAGE]));
        }

        $values = [];

        foreach ($selected as $document) {
            if (self::isSigned($visit, $document)) {
                continue;
            }

            foreach (self::columns($document) as $column) {
                $values[$column] = null;
            }
        }

        if ($values === []) {
            return;
        }

        $visit->forceFill($values)->save();
    }

    public static function summary(?Visit $visit, string $document): ?string
    {
        if ($visit === null) {
            return null;
        }

        $parts = match ($document) {
            'e025' => [self::clip($visit->e025_complaint)],
            'diagnosis' => [
                self::clip(self::diagnosisLabel($visit->diagnosis_code)),
                self::clip($visit->diagnosis_notes),
            ],
            'referral' => [self::clip(self::referralLabel($visit->referral_type))],
            'prescription' => [self::clip($visit->prescription_name)],
            default => [],
        };

        $text = implode(' · ', array_values(array_filter($parts)));

        return $text === '' ? null : $text;
    }

    private static function clip(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : Str::limit($value, 160);
    }

    private static function diagnosisLabel(mixed $code): string
    {
        $code = trim((string) $code);

        if ($code === '') {
            return '';
        }

        return (string) (EspbiDiagnosis::codeOptions()[$code] ?? $code);
    }

    private static function referralLabel(mixed $code): string
    {
        $code = trim((string) $code);

        if ($code === '') {
            return '';
        }

        return (string) (EspbiReferral::typeOptions()[$code] ?? $code);
    }

    /**
     * @return array<string, string>
     */
    public static function options(?Visit $visit): array
    {
        $options = [];

        foreach (self::LABELS as $document => $label) {
            if (self::hasContent($visit, $document) && ! self::isSigned($visit, $document)) {
                $options[$document] = $label;
            }
        }

        return $options;
    }

    /**
     * Kiti to paties paciento vizitai, kuriuose dar yra nepasirašytų dokumentų.
     * Raktas yra „vizito id-dokumentas“.
     *
     * @return array<string, string>
     */
    public static function elsewhere(?Visit $visit): array
    {
        if (! $visit instanceof Visit || ! $visit->exists || $visit->customer_id === null) {
            return [];
        }

        $options = [];

        $others = Visit::query()
            ->where('customer_id', $visit->customer_id)
            ->whereKeyNot($visit->getKey())
            ->orderByDesc('visit_starts')
            ->get();

        foreach ($others as $other) {
            $when = $other->visit_starts?->timezone((string) config('app.timezone'))->format('Y-m-d H:i');

            foreach (self::options($other) as $document => $label) {
                $options[$other->getKey().'-'.$document] = trim($when.' · '.$label);
            }
        }

        return $options;
    }

    public static function receipt(string $document): Placeholder
    {
        return Placeholder::make($document.'_receipt')
            ->hiddenLabel()
            ->content(function (?Visit $record) use ($document): string {
                if (! self::isSigned($record, $document)) {
                    return '';
                }

                $signedAt = $record->getAttribute($document.'_signed_at');
                $identifier = (string) $record->getAttribute($document.'_espbi_id');

                return 'Sukurta '.$signedAt->timezone(config('app.timezone'))->format('Y-m-d H:i:s').', ESPBI ID '.$identifier;
            })
            ->visible(fn (?Visit $record): bool => self::isSigned($record, $document))
            ->dehydrated(false)
            ->columnSpanFull();
    }

    /**
     * @return array<int, Component>
     */
    public static function signedView(string $document): array
    {
        return [
            Flex::make([
                self::receipt($document),
                Actions::make([
                    Action::make('fetchEspbi'.$document)
                        ->label('Gauti duomenis iš ESPBI')
                        ->cancelParentActions(false)
                        ->action(function (Visit $record, Set $set) use ($document): void {
                            try {
                                $text = app(PreviewSignedDocument::class)->show($record, $document);
                            } catch (Throwable $exception) {
                                Notification::make()
                                    ->title($exception->getMessage())
                                    ->danger()
                                    ->send();

                                return;
                            }

                            $set($document.'_espbi_view', $text, shouldCallUpdatedHooks: true);
                        }),
                ])
                    ->key('espbiFetch'.$document),
            ])
                ->from('md')
                ->verticalAlignment(VerticalAlignment::Center)
                ->visible(fn (?Visit $record): bool => self::isSigned($record, $document))
                ->columnSpanFull(),

            Textarea::make($document.'_espbi_view')
                ->hiddenLabel()
                ->readOnly()
                ->rows(12)
                ->dehydrated(false)
                ->partiallyRenderAfterStateUpdated()
                ->extraInputAttributes([
                    'style' => 'border:0;background:transparent;padding:0.75rem 1rem;box-shadow:none;resize:vertical;',
                ])
                ->visible(fn (?Visit $record, Get $get): bool => self::isSigned($record, $document) && filled($get($document.'_espbi_view')))
                ->columnSpanFull(),
        ];
    }

    /**
     * @param  array<int, Component>  $components
     * @return array<int, Component>
     */
    public static function untilSigned(string $document, array $components): array
    {
        $columns = self::columns($document);

        foreach ($components as $component) {
            $component->hidden(fn (?Visit $record): bool => self::isSigned($record, $document));

            $name = method_exists($component, 'getName') ? $component->getName() : null;

            if (is_string($name) && in_array($name, $columns, true) && method_exists($component, 'dehydrated')) {
                $component->dehydrated(fn (?Visit $record): bool => ! self::isSigned($record, $document));
            }
        }

        return $components;
    }
}
