<?php

namespace App\Filament\Forms;

use App\Models\CatalogItem;
use App\Models\ReferralTemplate;
use App\Services\Espbi\EspbiCatalog;
use App\Services\Espbi\EspbiDocuments;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Component;

class EspbiReferral
{
    /**
     * Vizito tekstai, be kurių E027 siuntimo ESPBI nepriima.
     *
     * @var array<string, string>
     */
    public const TEXTS = [
        'referral_complaint' => 'Nusiskundimai',
        'referral_anamnesis' => 'Anamnezė',
        'referral_objective' => 'Būklės įvertinimas',
        'referral_treatment' => 'Taikytas gydymas',
    ];

    /**
     * @return array<int, Component>
     */
    public static function fields(): array
    {
        return [
            EspbiPersonalCode::field('espbi_personal_code_referral'),
            ...EspbiDocuments::signedView('referral'),

            ...EspbiDocuments::untilSigned('referral', [
                Placeholder::make('referral_hint')
                    ->hiddenLabel()
                    ->content('Reikia atvykimo ir diagnozės.')
                    ->dehydrated(false)
                    ->columnSpanFull(),

                TemplateChoice::make('referral_template', ReferralTemplate::class, TemplateSave::map('referral')),

                Select::make('referral_type')
                    ->label('Siuntimas (E027)')
                    ->options(fn (): array => self::typeOptions())
                    ->searchable()
                    ->markAsRequired()
                    ->native(false),

                self::text('referral_note', 'Papildomas aprašymas specialistui'),

                ...array_map(
                    fn (string $label, string $name): Textarea => self::text($name, $label),
                    self::TEXTS,
                    array_keys(self::TEXTS),
                ),
            ]),

            ...TemplateSave::fields('referral'),
        ];
    }

    private static function text(string $name, string $label): Textarea
    {
        return Textarea::make($name)
            ->label($label)
            ->rows(3)
            ->maxLength(400)
            ->markAsRequired();
    }

    /**
     * @return array<string, string>
     */
    public static function typeOptions(): array
    {
        $saved = CatalogItem::query()
            ->where('catalog', CatalogItem::REFERRAL_TYPE)
            ->orderBy('code')
            ->pluck('name', 'code')
            ->all();

        return $saved === [] ? app(EspbiCatalog::class)->referralTypes() : $saved;
    }
}
