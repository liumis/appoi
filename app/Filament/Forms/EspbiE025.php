<?php

namespace App\Filament\Forms;

use App\Models\VisitDescription;
use App\Services\Espbi\EspbiDocuments;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Component;

class EspbiE025
{
    /**
     * @return array<int, Component>
     */
    public static function fields(): array
    {
        return [
            EspbiPersonalCode::field('espbi_personal_code_e025'),
            ...EspbiDocuments::signedView('e025'),

            ...EspbiDocuments::untilSigned('e025', [
                Placeholder::make('e025_hint')
                    ->hiddenLabel()
                    ->content('Privalomi nusiskundimai, anamnezė, būklės įvertinimas, taikytas gydymas ir rekomendacijos. Planas, tyrimai ir pastabos neprivalomi. Išsaugojus atvykimas paruošiamas eilėje, jei jo dar nėra.')
                    ->dehydrated(false)
                    ->columnSpanFull(),

                TemplateChoice::make(
                    'e025_template',
                    VisitDescription::class,
                    TemplateSave::map('e025'),
                    keepFilled: true,
                )->helperText('Užpildyti šablono laukai įrašomi į formą. Tušti šablono laukai esamo teksto nekeičia.'),

                self::text('e025_complaint', 'Nusiskundimai', true),
                self::text('e025_anamnesis', 'Anamnezė', true),
                self::text('e025_objective', 'Būklės įvertinimas', true),
                self::text('e025_plan', 'Tyrimų ir konsultacijų planas'),
                self::text('e025_tests', 'Atliktų tyrimų aprašymas'),
                self::text('e025_treatment', 'Taikytas gydymas', true),
                self::text('e025_recommendations', 'Rekomendacijos', true),
                self::text('e025_remarks', 'Pastabos'),
            ]),

            ...TemplateSave::fields('e025'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function columns(): array
    {
        return [
            'e025_complaint',
            'e025_anamnesis',
            'e025_objective',
            'e025_plan',
            'e025_tests',
            'e025_treatment',
            'e025_recommendations',
            'e025_remarks',
        ];
    }

    private static function text(string $name, string $label, bool $required = false): Textarea
    {
        return Textarea::make($name)
            ->label($label)
            ->markAsRequired($required)
            ->rows(3)
            ->maxLength(400);
    }
}
