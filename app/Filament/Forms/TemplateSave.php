<?php

namespace App\Filament\Forms;

use App\Models\ArrivalTemplate;
use App\Models\DiagnosisTemplate;
use App\Models\PrescriptionTemplate;
use App\Models\ReferralTemplate;
use App\Models\Visit;
use App\Models\VisitDescription;
use App\Services\Espbi\EspbiCatalog;
use App\Services\Espbi\EspbiDocuments;
use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class TemplateSave
{
    /**
     * @return array<int, Component>
     */
    public static function fields(string $key): array
    {
        return [
            Checkbox::make(self::flag($key))
                ->label('Išsaugoti kaip šabloną')
                ->live()
                ->visible(fn (?Visit $record, Get $get): bool => self::shown($key, $record, $get))
                ->columnSpanFull(),

            TextInput::make(self::name($key))
                ->label('Pavadinimas')
                ->maxLength(255)
                ->visible(fn (?Visit $record, Get $get): bool => self::shown($key, $record, $get) && self::checked($get(self::flag($key))))
                ->required(fn (Get $get): bool => self::checked($get(self::flag($key))))
                ->rule(function (Get $get) use ($key): Closure {
                    return function (string $attribute, mixed $value, Closure $fail) use ($get, $key): void {
                        $missing = self::missing($key, self::attributes($key, (string) $value, self::values($get)));

                        if ($missing !== []) {
                            $fail('Šablonui reikia '.self::list($missing).'.');
                        }
                    };
                })
                ->columnSpanFull(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function map(string $key): array
    {
        return self::definitions()[$key]['map'];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function pull(array &$data): int
    {
        $pending = [];

        foreach (self::definitions() as $key => $definition) {
            $save = self::checked($data[self::flag($key)] ?? false);
            $name = trim((string) ($data[self::name($key)] ?? ''));
            unset($data[self::flag($key)], $data[self::name($key)]);

            if (! $save) {
                continue;
            }

            $attributes = self::attributes($key, $name, $data);
            $missing = self::missing($key, $attributes);

            if ($name === '' || $missing !== []) {
                throw ValidationException::withMessages([
                    self::name($key) => $name === ''
                        ? 'Įrašykite šablono pavadinimą.'
                        : 'Šablonui reikia '.self::list($missing).'.',
                ]);
            }

            $pending[] = [$definition['model'], $attributes];
        }

        foreach (array_values(self::map('arrival')) as $field) {
            unset($data[$field]);
        }

        foreach ($pending as [$model, $attributes]) {
            $model::query()->create($attributes);
        }

        return count($pending);
    }

    public static function announce(int $count): void
    {
        if ($count < 1) {
            return;
        }

        Notification::make()
            ->title($count === 1 ? 'Šablonas išsaugotas' : 'Šablonai išsaugoti')
            ->success()
            ->send();
    }

    public static function clear(object $livewire): void
    {
        $paths = [];

        if (property_exists($livewire, 'mountedActions') && is_array($livewire->mountedActions) && $livewire->mountedActions !== []) {
            $paths[] = 'mountedActions.'.array_key_last($livewire->mountedActions).'.data';
        }

        if (property_exists($livewire, 'data')) {
            $paths[] = 'data';
        }

        foreach ($paths as $path) {
            foreach (array_keys(self::definitions()) as $key) {
                data_set($livewire, $path.'.'.self::flag($key), false);
                data_set($livewire, $path.'.'.self::name($key), null);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function attributes(string $key, string $name, array $data): array
    {
        $attributes = [
            'name' => trim($name),
            'is_default' => false,
        ];

        foreach (self::map($key) as $column => $field) {
            if ($column === 'name') {
                continue;
            }

            $value = $data[$field] ?? null;
            $attributes[$column] = is_string($value) ? (trim($value) === '' ? null : trim($value)) : (filled($value) ? $value : null);
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private static function missing(string $key, array $attributes): array
    {
        $missing = [];

        foreach (self::definitions()[$key]['required'] as $column => $label) {
            if (blank($attributes[$column] ?? null)) {
                $missing[] = $label;
            }
        }

        if ($key === 'diagnosis' && in_array((string) ($attributes['status'] ?? ''), app(EspbiCatalog::class)->closedStatuses(), true) && blank($attributes['circumstances'] ?? null)) {
            $missing[] = 'sprendimo aplinkybių';
        }

        return $missing;
    }

    /**
     * @param  list<string>  $labels
     */
    private static function list(array $labels): string
    {
        return implode(' ir ', $labels);
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(Get $get): array
    {
        $values = [];

        foreach (self::definitions() as $definition) {
            foreach ($definition['map'] as $field) {
                $values[$field] = $get($field);
            }
        }

        return $values;
    }

    private static function shown(string $key, ?Visit $record, Get $get): bool
    {
        if ($key === 'arrival') {
            return (bool) $record?->exists && blank($get('espbi_arrived_at'));
        }

        return ! EspbiDocuments::isSigned($record, $key);
    }

    private static function checked(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private static function flag(string $key): string
    {
        return 'save_'.$key.'_template';
    }

    private static function name(string $key): string
    {
        return $key.'_template_name';
    }

    /**
     * @return array<string, array{model: class-string<Model>, map: array<string, string>, required: array<string, string>}>
     */
    private static function definitions(): array
    {
        return [
            'e025' => [
                'model' => VisitDescription::class,
                'map' => collect(VisitDescription::FIELDS)
                    ->mapWithKeys(fn (string $label, string $field): array => [$field => 'e025_'.$field])
                    ->all(),
                'required' => [],
            ],
            'diagnosis' => [
                'model' => DiagnosisTemplate::class,
                'map' => [
                    'code' => 'diagnosis_code',
                    'type' => 'diagnosis_type',
                    'status' => 'diagnosis_status',
                    'verification' => 'diagnosis_verification',
                    'severity' => 'diagnosis_severity',
                    'notes' => 'diagnosis_notes',
                    'circumstances' => 'diagnosis_circumstances',
                    'complaint' => 'diagnosis_complaint',
                    'anamnesis' => 'diagnosis_anamnesis',
                    'objective' => 'diagnosis_objective',
                    'treatment' => 'diagnosis_treatment',
                    'recommendations' => 'diagnosis_recommendations',
                ],
                'required' => [
                    'code' => 'TLK-10-AM kodo',
                    'type' => 'tipo',
                    'status' => 'būsenos',
                    'verification' => 'tikrumo',
                    'complaint' => 'nusiskundimų',
                    'anamnesis' => 'anamnezės',
                    'objective' => 'būklės įvertinimo',
                    'treatment' => 'taikyto gydymo',
                    'recommendations' => 'rekomendacijų',
                ],
            ],
            'referral' => [
                'model' => ReferralTemplate::class,
                'map' => [
                    'type' => 'referral_type',
                    'note' => 'referral_note',
                    'complaint' => 'referral_complaint',
                    'anamnesis' => 'referral_anamnesis',
                    'objective' => 'referral_objective',
                    'treatment' => 'referral_treatment',
                ],
                'required' => [
                    'type' => 'kvalifikacijos',
                    'note' => 'aprašymo',
                    'complaint' => 'nusiskundimų',
                    'anamnesis' => 'anamnezės',
                    'objective' => 'būklės įvertinimo',
                    'treatment' => 'taikyto gydymo',
                ],
            ],
            'prescription' => [
                'model' => PrescriptionTemplate::class,
                'map' => [
                    'name' => 'prescription_name',
                    'type' => 'prescription_type',
                    'substance' => 'prescription_substance',
                    'strength' => 'prescription_strength',
                    'form' => 'prescription_form',
                    'making' => 'prescription_making',
                    'dosage' => 'prescription_dosage',
                ],
                'required' => [
                    'type' => 'recepto tipo',
                    'dosage' => 'vartojimo nurodymo',
                ],
            ],
            'arrival' => [
                'model' => ArrivalTemplate::class,
                'map' => [
                    'help_type' => 'help_type',
                    'event_class' => 'event_class',
                    'encounter_type' => 'encounter_type',
                    'service_reason' => 'service_reason',
                ],
                'required' => [],
            ],
        ];
    }
}
