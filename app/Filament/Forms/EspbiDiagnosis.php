<?php

namespace App\Filament\Forms;

use App\Models\CatalogItem;
use App\Models\Diagnosis;
use App\Models\DiagnosisTemplate;
use App\Models\Visit;
use App\Services\Espbi\EspbiCatalog;
use App\Services\Espbi\EspbiDocuments;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;

class EspbiDiagnosis
{
    /**
     * Vizito tekstai, be kurių diagnozės paketo ESPBI nepriima.
     *
     * @var array<string, string>
     */
    public const TEXTS = [
        'diagnosis_complaint' => 'Nusiskundimai',
        'diagnosis_anamnesis' => 'Anamnezė',
        'diagnosis_objective' => 'Būklės įvertinimas',
        'diagnosis_treatment' => 'Taikytas gydymas',
        'diagnosis_recommendations' => 'Rekomendacijos',
    ];

    /**
     * @return array<int, Component>
     */
    public static function fields(): array
    {
        $catalog = app(EspbiCatalog::class);

        return [
            EspbiPersonalCode::field('espbi_personal_code_diagnosis'),
            ...EspbiDocuments::signedView('diagnosis'),

            ...EspbiDocuments::untilSigned('diagnosis', [
                Placeholder::make('diagnosis_hint')
                    ->hiddenLabel()
                    ->content('Kodas, tipas, būsena, tikrumas ir data privalomi. Aprašymas ir sunkumas neprivalomi. Aplinkybės privalomos, kai būsena išspręsta, panaikinta arba paneigta. Išsaugojus atvykimas paruošiamas eilėje, jei jo dar nėra.')
                    ->dehydrated(false)
                    ->columnSpanFull(),

                TemplateChoice::make('diagnosis_template', DiagnosisTemplate::class, TemplateSave::map('diagnosis')),

                Select::make('diagnosis_code')
                    ->label('TLK-10-AM')
                    ->options(fn (): array => self::codeOptions())
                    ->searchable()
                    ->markAsRequired()
                    ->native(false),

                Select::make('diagnosis_type')
                    ->label('Tipas')
                    ->options(fn (): array => self::catalogOptions(CatalogItem::DIAGNOSIS_TYPE, $catalog->diagnosisTypes()))
                    ->markAsRequired()
                    ->native(false),

                Select::make('diagnosis_status')
                    ->label('Būsena')
                    ->options(fn (): array => self::catalogOptions(CatalogItem::DIAGNOSIS_STATUS, $catalog->clinicalStatuses()))
                    ->live()
                    ->markAsRequired()
                    ->native(false),

                Select::make('diagnosis_verification')
                    ->label('Tikrumas')
                    ->options(fn (): array => self::catalogOptions(CatalogItem::DIAGNOSIS_VERIFICATION, $catalog->verificationStatuses()))
                    ->markAsRequired()
                    ->native(false),

                Select::make('diagnosis_severity')
                    ->label('Sunkumas')
                    ->options(fn (): array => self::catalogOptions(CatalogItem::DIAGNOSIS_SEVERITY, $catalog->severities()))
                    ->placeholder('Nenurodytas')
                    ->native(false),

                DatePicker::make('diagnosis_date')
                    ->label('Nustatymo data')
                    ->default(fn (): string => now()->toDateString())
                    ->afterStateHydrated(function (DatePicker $component, mixed $state): void {
                        if (blank($state)) {
                            $component->state(now()->toDateString());
                        }
                    })
                    ->markAsRequired()
                    ->native(false)
                    ->displayFormat('Y-m-d'),

                Textarea::make('diagnosis_notes')
                    ->label('Detalus aprašymas')
                    ->rows(3)
                    ->maxLength(400),

                Textarea::make('diagnosis_circumstances')
                    ->label('Sprendimo aplinkybės')
                    ->rows(3)
                    ->maxLength(400)
                    ->markAsRequired(fn (Get $get): bool => in_array((string) $get('diagnosis_status'), $catalog->closedStatuses(), true)),

                ...array_map(
                    fn (string $label, string $name): Textarea => Textarea::make($name)
                        ->label($label)
                        ->rows(3)
                        ->maxLength(400)
                        ->markAsRequired(),
                    self::TEXTS,
                    array_keys(self::TEXTS),
                ),
            ]),

            ...TemplateSave::fields('diagnosis'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function codeOptions(): array
    {
        $codes = app(EspbiCatalog::class)->diagnosisCodes();
        $saved = Diagnosis::query()
            ->whereIn('code', array_keys($codes))
            ->pluck('name', 'code');
        $options = [];

        foreach ($codes as $code => $name) {
            $options[$code] = $code.' '.($saved[$code] ?? $name);
        }

        return $options;
    }

    /**
     * @param  array<string, string>  $fallback
     * @return array<string, string>
     */
    public static function catalogOptions(string $catalog, array $fallback): array
    {
        $saved = CatalogItem::query()
            ->where('catalog', $catalog)
            ->orderBy('id')
            ->pluck('name', 'code')
            ->all();

        return $saved === [] ? $fallback : $saved;
    }

    public static function normalize(Visit $visit): void
    {
        $started = false;

        foreach (EspbiDocuments::columns('diagnosis') as $column) {
            if ($column === 'diagnosis_date') {
                continue;
            }

            if (filled($visit->getAttribute($column))) {
                $started = true;
                break;
            }
        }

        if (! $started) {
            $visit->diagnosis_date = null;

            return;
        }

        if (blank($visit->diagnosis_date)) {
            $visit->diagnosis_date = now()->toDateString();
        }
    }
}
