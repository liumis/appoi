<?php

namespace App\Filament\Forms;

use App\Models\CatalogItem;
use App\Models\Prescription;
use App\Models\PrescriptionTemplate;
use App\Models\Visit;
use App\Services\Espbi\EspbiCatalog;
use App\Services\Espbi\EspbiDocuments;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;

class EspbiPrescription
{
    /**
     * @return array<int, Component>
     */
    public static function fields(): array
    {
        return [
            EspbiPersonalCode::field('espbi_personal_code_prescription'),
            ...EspbiDocuments::signedView('prescription'),

            ...EspbiDocuments::untilSigned('prescription', [
                Placeholder::make('prescription_hint')
                    ->hiddenLabel()
                    ->content('Pavadinimas ir vartojimas privalomi. Veiklioji medžiaga, stiprumas, forma ir gaminimo aprašymas neprivalomi. Tipui „Vaistas“ pasirenkamas produktas iš vaistų registro. Reikia atvykimo.')
                    ->dehydrated(false)
                    ->columnSpanFull(),

                TemplateChoice::make('prescription_template', PrescriptionTemplate::class, TemplateSave::map('prescription')),

                Select::make('prescription_type')
                    ->label('Receptas (EREC01)')
                    ->options(fn (): array => self::typeOptions())
                    ->searchable()
                    ->live()
                    ->markAsRequired()
                    ->native(false)
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        if ($state !== 'va') {
                            $set('prescription_product_id', null);
                        }
                    }),

                Select::make('prescription_product_id')
                    ->label('Vaistas')
                    ->visible(fn (Get $get): bool => self::isMedicine($get))
                    ->searchable()
                    ->native(false)
                    ->markAsRequired()
                    ->columnSpanFull()
                    ->helperText('Sąrašas iš vaistų registro.')
                    ->getSearchResultsUsing(fn (string $search): array => self::productOptions($search))
                    ->getOptionLabelUsing(fn (mixed $value): ?string => self::productName(is_scalar($value) ? (string) $value : null))
                    ->afterStateUpdated(function (mixed $state, Set $set): void {
                        $name = self::productName(is_scalar($state) ? (string) $state : null);

                        if ($name !== null) {
                            $set('prescription_name', $name);
                        }
                    }),

                Textarea::make('prescription_name')
                    ->label('Pavadinimas')
                    ->rows(3)
                    ->maxLength(400)
                    ->markAsRequired()
                    ->visible(fn (Get $get): bool => ! self::isMedicine($get)),

                Textarea::make('prescription_substance')
                    ->label('Veiklioji medžiaga')
                    ->rows(3)
                    ->maxLength(400)
                    ->visible(fn (Get $get): bool => ! self::isMedicine($get)),

                Textarea::make('prescription_strength')
                    ->label('Stiprumas')
                    ->rows(3)
                    ->maxLength(400)
                    ->visible(fn (Get $get): bool => ! self::isMedicine($get)),

                Textarea::make('prescription_form')
                    ->label('Farmacinė forma')
                    ->rows(3)
                    ->maxLength(400)
                    ->visible(fn (Get $get): bool => ! self::isMedicine($get)),

                Textarea::make('prescription_making')
                    ->label('Gaminimo aprašymas')
                    ->rows(3)
                    ->maxLength(400)
                    ->visible(fn (Get $get): bool => ! self::isMedicine($get)),

                Textarea::make('prescription_dosage')
                    ->label('Vartojimo nurodymas')
                    ->rows(3)
                    ->maxLength(400)
                    ->markAsRequired(),
            ]),

            ...TemplateSave::fields('prescription'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function typeOptions(): array
    {
        $types = app(EspbiCatalog::class)->prescriptionTypes();
        $usable = [];

        foreach ($types as $code => $type) {
            if ($type['usable']) {
                $usable[$code] = $type['title'];
            }
        }

        $saved = CatalogItem::query()
            ->where('catalog', CatalogItem::PRESCRIPTION_TYPE)
            ->orderBy('code')
            ->pluck('name', 'code')
            ->all();

        if ($saved === []) {
            return $usable;
        }

        return array_filter(
            $saved,
            fn (string $name, string $code): bool => $types[$code]['usable'] ?? true,
            ARRAY_FILTER_USE_BOTH,
        );
    }

    public static function normalize(Visit $visit): void
    {
        if ($visit->prescription_type !== 'va') {
            $visit->prescription_product_id = null;

            return;
        }

        $name = self::productName($visit->prescription_product_id);

        if ($name === null) {
            return;
        }

        $visit->prescription_name = $name;
        $visit->prescription_substance = null;
        $visit->prescription_strength = null;
        $visit->prescription_form = null;
        $visit->prescription_making = null;
    }

    private static function isMedicine(Get $get): bool
    {
        return $get('prescription_type') === 'va';
    }

    /**
     * @return array<string, string>
     */
    private static function productOptions(string $search): array
    {
        $search = trim($search);

        if (mb_strlen($search) < 2) {
            return [];
        }

        $like = '%'.addcslashes($search, '%_\\').'%';

        return Prescription::query()
            ->where(function (Builder $query) use ($like): void {
                $query->where('name', 'like', $like)
                    ->orWhere('external_id', 'like', $like);
            })
            ->orderBy('name')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (Prescription $row): array => [$row->external_id => $row->name])
            ->all();
    }

    private static function productName(mixed $id): ?string
    {
        $id = trim((string) $id);

        if ($id === '') {
            return null;
        }

        $name = Prescription::query()->where('external_id', $id)->value('name');

        return is_string($name) && $name !== '' ? $name : null;
    }
}
