<?php

namespace App\Filament\Forms;

use App\Models\Visit;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

class DentalCertificate
{
    public const PRESENT = 'present';

    public const ABSENT = 'absent';

    /**
     * @var array<string, string>
     */
    public const DENTITION = [
        self::PRESENT => 'Yra',
        self::ABSENT => 'Nėra',
    ];

    /**
     * @var array<string, string>
     */
    public const BITE = [
        'none' => 'Nėra',
        'teeth' => 'Pavienių dantų',
        'jaws' => 'Žandikaulių',
    ];

    public static function tab(): Tab
    {
        return Tab::make('Dantų patikra')
            ->badge(fn (Get $get): ?int => self::complete($get) ? 1 : null)
            ->extraAttributes(['data-dental' => 'true'])
            ->schema([
                Placeholder::make('dental_hint')
                    ->hiddenLabel()
                    ->dehydrated(false)
                    ->columnSpanFull()
                    ->content('E027-1 II dalis „Dantų ir žandikaulių būklės įvertinimas“. Įrašomas dantų skaičius, ne danties numeris. 0 reiškia, kad tokių dantų nėra.'),

                DatePicker::make('dental_issued_on')
                    ->label('Išdavimo data')
                    ->native(false)
                    ->displayFormat('Y-m-d')
                    ->default(fn (): string => now()->toDateString())
                    ->afterStateHydrated(function (DatePicker $component, mixed $state): void {
                        if (blank($state)) {
                            $component->state(now()->toDateString());
                        }
                    })
                    ->maxDate(now())
                    ->live(),

                Placeholder::make('dental_valid_until')
                    ->label('Galioja iki')
                    ->dehydrated(false)
                    ->content(function (Get $get): HtmlString {
                        $until = self::preview($get);
                        $reason = match ($until['months'] ?? null) {
                            6 => '6 mėn., nes yra ėduonies',
                            12 => '12 mėn., ėduonies nėra',
                            default => '',
                        };

                        return new HtmlString(
                            '<div class="fi-input-wrp"><input type="text" readonly tabindex="-1" class="fi-input" value="'.e($until['date'] ?? '').'" aria-label="Galioja iki"></div>'
                            .($reason === '' ? '' : '<p class="fi-fo-field-wrp-helper-text">'.e($reason).'</p>'),
                        );
                    }),

                self::dentition('primary', 'Pieniniai dantys', 20),
                self::dentition('permanent', 'Nuolatiniai dantys', 32),

                Radio::make('dental_bite')
                    ->label('Sąkandžio patologija')
                    ->options(self::BITE)
                    ->inline()
                    ->live()
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    public static function appliesTo(?Visit $visit): bool
    {
        if ($visit === null || ! $visit->exists) {
            return false;
        }

        $birthdate = $visit->customer?->birthdate;

        if ($birthdate === null) {
            return false;
        }

        $on = ($visit->visit_starts ?? now())
            ->timezone((string) config('app.timezone'))
            ->startOfDay();

        return $birthdate->copy()->startOfDay()->addYears(20)->greaterThan($on);
    }

    public static function normalize(Visit $visit): void
    {
        foreach (['primary', 'permanent'] as $set) {
            $status = $visit->getAttribute("dental_{$set}_status");

            if (! in_array($status, [self::PRESENT, self::ABSENT], true)) {
                $visit->setAttribute("dental_{$set}_status", null);
                $status = null;
            }

            if ($status !== self::PRESENT) {
                $visit->setAttribute("dental_{$set}_k", null);
                $visit->setAttribute("dental_{$set}_p", null);
                $visit->setAttribute("dental_{$set}_i", null);
            }
        }

        if (! is_string($visit->dental_bite) || ! array_key_exists($visit->dental_bite, self::BITE)) {
            $visit->dental_bite = null;
        }

        $started = filled($visit->dental_primary_status)
            || filled($visit->dental_permanent_status)
            || filled($visit->dental_bite);

        if (! $started) {
            $visit->dental_issued_on = null;

            return;
        }

        if (blank($visit->dental_issued_on)) {
            $visit->dental_issued_on = now()->toDateString();
        }
    }

    /**
     * @return array{date: string, months: int}|null
     */
    private static function preview(Get $get): ?array
    {
        $issued = $get('dental_issued_on');

        if (blank($issued) && in_array($get('dental_primary_status'), [self::PRESENT, self::ABSENT], true) && in_array($get('dental_permanent_status'), [self::PRESENT, self::ABSENT], true)) {
            $issued = now()->toDateString();
        }

        return self::expires(
            $issued,
            $get('dental_primary_status'),
            $get('dental_primary_k'),
            $get('dental_permanent_status'),
            $get('dental_permanent_k'),
        );
    }

    /**
     * @return array{date: string, months: int}|null
     */
    public static function expires(mixed $issued, mixed $primary, mixed $primaryK, mixed $permanent, mixed $permanentK): ?array
    {
        if (blank($issued) || ! in_array($primary, [self::PRESENT, self::ABSENT], true) || ! in_array($permanent, [self::PRESENT, self::ABSENT], true)) {
            return null;
        }

        $caries = ($primary === self::PRESENT && (int) $primaryK > 0)
            || ($permanent === self::PRESENT && (int) $permanentK > 0);

        $until = Carbon::parse($issued)->startOfDay()->addMonths($caries ? 6 : 12);

        return [
            'date' => $until->toDateString(),
            'months' => $caries ? 6 : 12,
        ];
    }

    public static function complete(Get $get): bool
    {
        return self::expires(
            $get('dental_issued_on') ?: now()->toDateString(),
            $get('dental_primary_status'),
            $get('dental_primary_k'),
            $get('dental_permanent_status'),
            $get('dental_permanent_k'),
        ) !== null
            && self::countsReady($get, 'primary')
            && self::countsReady($get, 'permanent')
            && array_key_exists((string) $get('dental_bite'), self::BITE);
    }

    /**
     * @return array<string, mixed>
     */
    public static function formState(Visit $visit): array
    {
        return [
            'dental_issued_on' => $visit->dental_issued_on?->toDateString() ?? now()->toDateString(),
            'dental_primary_status' => $visit->dental_primary_status,
            'dental_primary_k' => $visit->dental_primary_k,
            'dental_primary_p' => $visit->dental_primary_p,
            'dental_primary_i' => $visit->dental_primary_i,
            'dental_permanent_status' => $visit->dental_permanent_status,
            'dental_permanent_k' => $visit->dental_permanent_k,
            'dental_permanent_p' => $visit->dental_permanent_p,
            'dental_permanent_i' => $visit->dental_permanent_i,
            'dental_bite' => $visit->dental_bite,
        ];
    }

    private static function countsReady(Get $get, string $set): bool
    {
        if ($get("dental_{$set}_status") === self::ABSENT) {
            return true;
        }

        if ($get("dental_{$set}_status") !== self::PRESENT) {
            return false;
        }

        foreach (['k', 'p', 'i'] as $letter) {
            $value = $get("dental_{$set}_{$letter}");

            if ($value === null || $value === '') {
                return false;
            }
        }

        return true;
    }

    private static function dentition(string $set, string $title, int $max): Section
    {
        $letters = [
            'k' => 'k · karioziniai',
            'p' => 'p · plombuoti',
            'i' => 'i · išrauti dėl ėduonies',
        ];

        if ($set === 'permanent') {
            $letters = [
                'k' => 'K · karioziniai',
                'p' => 'P · plombuoti',
                'i' => 'I · išrauti dėl ėduonies',
            ];
        }

        return Section::make($title)
            ->columnSpanFull()
            ->columns(3)
            ->schema([
                Radio::make("dental_{$set}_status")
                    ->hiddenLabel()
                    ->options(self::DENTITION)
                    ->inline()
                    ->live()
                    ->columnSpanFull(),
                ...collect($letters)->map(fn (string $label, string $letter): TextInput => TextInput::make("dental_{$set}_{$letter}")
                    ->label($label)
                    ->integer()
                    ->minValue(0)
                    ->maxValue($max)
                    ->live(onBlur: true)
                    ->visible(fn (Get $get): bool => $get("dental_{$set}_status") === self::PRESENT)
                    ->required(fn (Get $get): bool => $get("dental_{$set}_status") === self::PRESENT)
                )->all(),
            ]);
    }
}
