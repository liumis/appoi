<?php

namespace App\Filament\Forms;

use App\Models\ArrivalTemplate;
use App\Models\CatalogItem;
use App\Models\Visit;
use App\Services\Espbi\ArrivalService;
use App\Services\Espbi\CreateVisitArrival;
use App\Services\Espbi\EspbiLogContext;
use App\Services\Espbi\PatientReferrals;
use App\Services\Espbi\PreviewEncounter;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\VerticalAlignment;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Throwable;

class EspbiArrival
{
    /**
     * @return array<int, Component>
     */
    public static function fields(): array
    {
        return [
            EspbiPersonalCode::field('espbi_personal_code_arrival'),

            Flex::make([
                Placeholder::make('espbi_arrival_state')
                    ->label('Atvykimas ESPBI')
                    ->content(fn (Get $get): string => self::statusText($get('espbi_arrived_at')))
                    ->dehydrated(false),

                Actions::make([
                    Action::make('previewEspbiArrival')
                        ->label('Peržiūrėti')
                        ->cancelParentActions(false)
                        ->visible(fn (?Visit $record): bool => filled($record?->espbi_arrived_at) && filled($record?->espbi_encounter_ref))
                        ->action(function (Visit $record, Set $set): void {
                            try {
                                $set('espbi_encounter_view', app(PreviewEncounter::class)->show($record));
                            } catch (Throwable $exception) {
                                Notification::make()
                                    ->title('Atvykimo peržiūrėti nepavyko.')
                                    ->body($exception->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                ])
                    ->key('espbiArrivalPreview')
                    ->visible(fn (?Visit $record): bool => filled($record?->espbi_arrived_at) && filled($record?->espbi_encounter_ref)),
            ])
                ->from('md')
                ->verticalAlignment(VerticalAlignment::End)
                ->visible(fn (?Visit $record): bool => (bool) $record?->exists)
                ->columnSpanFull(),

            Hidden::make('espbi_arrived_at')
                ->dehydrated(false)
                ->visible(fn (?Visit $record): bool => (bool) $record?->exists),

            Hidden::make('espbi_encounter_view')
                ->dehydrated(false)
                ->visible(fn (?Visit $record): bool => filled($record?->espbi_arrived_at)),

            Placeholder::make('espbi_encounter_view_text')
                ->hiddenLabel()
                ->content(fn (Get $get): HtmlString => new HtmlString(nl2br(e((string) $get('espbi_encounter_view')))))
                ->visible(fn (?Visit $record, Get $get): bool => filled($record?->espbi_arrived_at) && filled($get('espbi_encounter_view')))
                ->dehydrated(false)
                ->columnSpanFull(),

            ...self::choiceFields(),

            Hidden::make('espbi_referral_options')
                ->dehydrated(false)
                ->visible(fn (?Visit $record, Get $get): bool => (bool) $record?->exists && blank($get('espbi_arrived_at'))),

            Select::make('espbi_referral_id')
                ->label('Siuntimas')
                ->options(function (Get $get): array {
                    $decoded = json_decode((string) $get('espbi_referral_options'), true);

                    return is_array($decoded) ? $decoded : [];
                })
                ->placeholder('Pasirinkite siuntimą')
                ->native(false)
                ->live()
                ->dehydrated(false)
                ->afterStateUpdated(function (mixed $state, Set $set): void {
                    if (filled($state)) {
                        $set('encounter_type', 'by_order');
                    }
                })
                ->helperText('ESPBI siuntimai, išduoti per 180 dienų ir dar neįvykdyti.')
                ->visible(fn (?Visit $record, Get $get): bool => (bool) $record?->exists && blank($get('espbi_arrived_at')) && filled($get('espbi_referral_options')))
                ->columnSpanFull(),

            ...TemplateSave::fields('arrival'),

            TextInput::make('espbi_pin')
                ->label('ESPBI PIN')
                ->password()
                ->revealable()
                ->dehydrated(false)
                ->maxLength(6)
                ->extraInputAttributes([
                    'inputmode' => 'numeric',
                    'autocomplete' => 'one-time-code',
                    'spellcheck' => 'false',
                ])
                ->helperText('Vizito gydytojo PIN. Į duomenų bazę neįrašomas.')
                ->visible(fn (?Visit $record, Get $get): bool => (bool) $record?->exists && blank($get('espbi_arrived_at')))
                ->columnSpanFull(),

            Actions::make([
                Action::make('fetchEspbiReferrals')
                    ->label('Gauti siuntimus')
                    ->cancelParentActions(false)
                    ->action(function (Visit $record, Get $get, Set $set): void {
                        self::referrals($record, $get, $set);
                    }),
                Action::make('createEspbiArrival')
                    ->label('Kurti atvykimą ESPBI')
                    ->cancelParentActions(false)
                    ->action(function (Visit $record, Get $get, Set $set): void {
                        self::send($record, [
                            'help_type' => $get('help_type'),
                            'event_class' => $get('event_class'),
                            'encounter_type' => $get('encounter_type'),
                            'service_reason' => $get('service_reason'),
                            'order_ref' => (string) ($get('espbi_referral_id') ?? ''),
                        ], $get, $set);
                    }),
            ])
                ->key('espbiArrivalActions')
                ->alignment(Alignment::Start)
                ->visible(fn (?Visit $record, Get $get): bool => (bool) $record?->exists && blank($get('espbi_arrived_at')))
                ->columnSpanFull(),
        ];
    }

    private static function referrals(Visit $record, Get $get, Set $set): void
    {
        if ((string) $get('customer_id') !== (string) $record->customer_id || (string) $get('doctor_id') !== (string) $record->doctor_id) {
            Notification::make()
                ->title('Pirmiausia išsaugokite vizitą. Siuntimai ieškomi pagal išsaugotą pacientą ir gydytoją.')
                ->danger()
                ->send();

            return;
        }

        $record->loadMissing('doctor');
        $code = EspbiPersonalCode::normalize($get('espbi_personal_code_arrival'));
        $requestorId = trim((string) $record->doctor?->espbi_practitioner_id);

        if ($code === '' || preg_match('/^\d+$/', $requestorId) !== 1) {
            Notification::make()
                ->title($code === '' ? 'Įveskite asmens kodą.' : 'Gydytojas neturi ESPBI specialisto numerio.')
                ->danger()
                ->send();

            return;
        }

        try {
            app(EspbiLogContext::class)->forVisit($record, null);
            $rows = app(PatientReferrals::class)->valid($code, $requestorId);
            $options = [];

            foreach ($rows as $row) {
                if ($row['ref'] !== '' && $row['label'] !== '') {
                    $options[$row['ref']] = $row['label'];
                }
            }

            $set('espbi_referral_options', $options === [] ? null : json_encode($options, JSON_UNESCAPED_UNICODE));
            $set('espbi_referral_id', null);

            $notice = Notification::make()
                ->title($options === [] ? 'Galiojančių siuntimų nerasta.' : 'Rasta siuntimų: '.count($options).'.');

            if ($options === []) {
                $notice->warning();
            } else {
                $notice->success();
            }

            $notice->send();
        } catch (Throwable $exception) {
            $set('espbi_referral_options', null);
            $set('espbi_referral_id', null);

            Notification::make()
                ->title('Siuntimų gauti nepavyko.')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    /**
     * @param  array{help_type?: string|null, event_class?: string|null, encounter_type?: string|null, service_reason?: string|null, order_ref?: string|null}  $choices
     */
    private static function send(Visit $record, array $choices, Get $get, Set $set): void
    {
        if ((string) $get('customer_id') !== (string) $record->customer_id || (string) $get('doctor_id') !== (string) $record->doctor_id) {
            Notification::make()
                ->title('Pirmiausia išsaugokite vizitą. Atvykimas kuriamas pagal išsaugotą pacientą ir gydytoją.')
                ->danger()
                ->send();

            return;
        }

        try {
            $visit = app(CreateVisitArrival::class)->create($record, $choices, EspbiPersonalCode::normalize($get('espbi_personal_code_arrival')), (string) ($get('espbi_pin') ?? ''));
            $set('espbi_pin', null);
            $set('espbi_arrived_at', $visit->espbi_arrived_at?->format('Y-m-d H:i:s'));
            EspbiPersonalCode::forgetCustomer($record->customer_id);

            Notification::make()
                ->title('Atvykimas ESPBI sukurtas.')
                ->success()
                ->send();
        } catch (Throwable $exception) {
            $set('espbi_pin', null);

            Notification::make()
                ->title('Atvykimo sukurti nepavyko.')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    /**
     * @return array<int, Select>
     */
    private static function choiceFields(): array
    {
        $visible = fn (?Visit $record, Get $get): bool => (bool) $record?->exists && blank($get('espbi_arrived_at'));

        return [
            TemplateChoice::make('arrival_template', ArrivalTemplate::class, TemplateSave::map('arrival'), keepFilled: true, overwrite: true)
                ->helperText('Užpildyti šablono laukai įrašomi į formą. Tušti šablono laukai esamų reikšmių nekeičia.')
                ->visible($visible),

            Select::make('help_type')
                ->label('Pagalbos tipas')
                ->options(fn (): array => self::options(CatalogItem::HELP_TYPE, ArrivalService::HELP_TYPES))
                ->default(ArrivalService::DENTAL_HELP_TYPE)
                ->markAsRequired()
                ->afterStateHydrated(function (Select $component, mixed $state): void {
                    if (blank($state)) {
                        $component->state(ArrivalService::DENTAL_HELP_TYPE);
                    }
                })
                ->native(false)
                ->visible($visible)
                ->columnSpanFull(),

            Select::make('event_class')
                ->label('Atvykimo įvykis')
                ->options(fn (): array => self::options(CatalogItem::ARRIVAL_EVENT, ArrivalService::EVENT_CLASSES))
                ->default(ArrivalService::DENTAL_EVENT_CLASS)
                ->markAsRequired()
                ->afterStateHydrated(function (Select $component, mixed $state): void {
                    if (blank($state)) {
                        $component->state(ArrivalService::DENTAL_EVENT_CLASS);
                    }
                })
                ->native(false)
                ->visible($visible)
                ->columnSpanFull(),

            Select::make('encounter_type')
                ->label('Atvykimo tipas')
                ->options(fn (): array => self::options(CatalogItem::ARRIVAL_TYPE, ArrivalService::ENCOUNTER_TYPES))
                ->placeholder('Nenurodytas')
                ->native(false)
                ->visible($visible)
                ->columnSpanFull(),

            Select::make('service_reason')
                ->label('Aptarnavimo būdas')
                ->options(fn (): array => self::options(CatalogItem::SERVICE_METHOD, ArrivalService::SERVICE_REASONS))
                ->placeholder('Nenurodytas')
                ->native(false)
                ->visible($visible)
                ->columnSpanFull(),
        ];
    }

    /**
     * @param  array<string, string>  $fallback
     * @return array<string, string>
     */
    public static function options(string $catalog, array $fallback): array
    {
        $saved = CatalogItem::query()
            ->where('catalog', $catalog)
            ->orderBy('id')
            ->pluck('name', 'code')
            ->all();

        return $saved === [] ? $fallback : $saved;
    }

    private static function statusText(mixed $value): string
    {
        if (blank($value)) {
            return 'Dar nesukurtas';
        }

        return 'Sukurta '.Carbon::parse($value)->timezone((string) config('app.timezone'))->format('Y-m-d H:i');
    }
}
