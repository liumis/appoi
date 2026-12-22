<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Filament\Concerns\AuthorizesArea;
use App\Models\CompanySetting;
use App\Services\Espbi\EspbiClient;
use App\Services\Espbi\EsveikataDoctors;
use App\Support\PanelAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use RuntimeException;
use Throwable;
use UnitEnum;

class CompanySettings extends Page
{
    use AuthorizesArea;

    protected static function accessArea(): string
    {
        return 'settings';
    }

    protected static ?string $slug = 'settings';

    protected static ?string $title = 'Nustatymai';

    protected static ?string $navigationLabel = 'Nustatymai';

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 3;

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    public function mount(): void
    {
        $setting = CompanySetting::query()->first();

        $this->form->fill([
            'name' => $setting->name ?? 'UAB "Dantida"',
            'jar' => $setting->jar ?? '144977842',
            'organization_id' => $setting->organization_id ?? '1000101345',
            'ipr_reception_id' => $setting->ipr_reception_id ?? '33592',
            'specialty_codes' => $setting->specialty_codes ?? '2261',
            'environment' => $setting->environment ?? 'production',
            'espbi_enabled' => $setting->espbi_enabled ?? true,
            'sms_enabled' => $setting->sms_enabled ?? false,
            'sms_gateway_key' => null,
            'calendar_slot_minutes' => CompanySetting::calendarSlotMinutes(),
            'private_key' => null,
            'mail_from_address' => $setting->mail_from_address ?? null,
            'mail_from_name' => $setting->mail_from_name ?? null,
            'resend_api_key' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Kalendorius')
                    ->schema([
                        Select::make('calendar_slot_minutes')
                            ->label('Tinklelio žingsnis')
                            ->options(collect(CompanySetting::CALENDAR_SLOT_OPTIONS)
                                ->mapWithKeys(fn (int $minutes): array => [$minutes => $minutes.' min.'])
                                ->all())
                            ->required()
                            ->native(false)
                            ->helperText('Kas kiek minučių kalendoriuje rodomos laiko eilutės ir pririšamas vizito laikas.'),
                    ]),

                Section::make('Paštas')
                    ->description('2FA kodai ir slaptažodžio priminimai siunčiami per Resend. Siuntėjo adresas turi priklausyti Resend patvirtintam domenui.')
                    ->schema([
                        TextInput::make('mail_from_address')
                            ->label('Siuntėjo el. paštas')
                            ->email()
                            ->maxLength(255)
                            ->required(fn (Get $get): bool => filled($get('resend_api_key')) || filled(CompanySetting::query()->value('resend_api_key'))),

                        TextInput::make('mail_from_name')
                            ->label('Siuntėjo vardas')
                            ->maxLength(255),

                        TextInput::make('resend_api_key')
                            ->label('Resend API raktas')
                            ->password()
                            ->revealable()
                            ->maxLength(255)
                            ->columnSpanFull()
                            ->placeholder(fn (): string => filled(CompanySetting::query()->value('resend_api_key')) ? 'Raktas išsaugotas' : '')
                            ->helperText('Raktas iš resend.com, skiltis API Keys. Tuščias laukas palieka jau išsaugotą raktą. Kol rakto nėra, laiškai lieka vietiniame žurnale.'),
                    ])
                    ->columns(2),

                Section::make('SMS')
                    ->schema([
                        Toggle::make('sms_enabled')
                            ->label('SMS siuntimas įjungtas')
                            ->helperText(fn (): string => filled(CompanySetting::smsGatewayKey())
                                ? 'Įjungus siunčiami priminimai ir tikrinami atsakymai. Išjungus žinutės nesiunčiamos.'
                                : 'SMS vartų raktas nenustatytas, todėl žinutės nebus siunčiamos, net jei jungiklis įjungtas.'),

                        TextInput::make('sms_gateway_key')
                            ->label('SMS vartų raktas')
                            ->password()
                            ->revealable()
                            ->maxLength(255)
                            ->placeholder(fn (): string => CompanySetting::hasSavedSmsGatewayKey() ? 'Raktas išsaugotas' : '')
                            ->helperText('Tuščias laukas palieka jau išsaugotą raktą. Jei lauke rakto nėra, naudojamas aplinkos kintamasis SMS_GATEWAY_KEY.'),
                    ]),

                Section::make('e.sveikata')
                    ->schema([
                        Toggle::make('espbi_enabled')
                            ->label('ESPBI įjungta')
                            ->helperText('Klinikos jungiklis. Kiekvienam gydytojui ESPBI įjungiama atskirai vartotojo kortelėje. Išjungus dingsta atvykimai, dokumentai, pasirašymas, šablonai ir klasifikatoriai.'),
                    ]),

                Section::make('Įmonė')
                    ->schema([
                        TextInput::make('name')
                            ->label('Pavadinimas')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('jar')
                            ->label('JAR kodas')
                            ->required()
                            ->maxLength(20)
                            ->helperText('ESPBI oauth_consumer_key.'),

                        TextInput::make('organization_id')
                            ->label('ESPBI organizacijos ID')
                            ->required()
                            ->maxLength(20)
                            ->helperText('Gamyboje 1000101345, mokymuose 1000141149.'),

                        TextInput::make('ipr_reception_id')
                            ->label('IPR registratūros ID')
                            ->maxLength(20),

                        TextInput::make('specialty_codes')
                            ->label('Specialybės kodas')
                            ->required()
                            ->maxLength(255)
                            ->helperText('LPK kodas. Siuntimų tipai iš ESPBI imami tik šiai šakai. Odontologams 2261. Keli kodai atskiriami kableliu.'),
                    ])
                    ->columns(2),

                Section::make('Prisijungimas')
                    ->schema([
                        Select::make('environment')
                            ->label('Aplinka')
                            ->options([
                                'production' => 'Gamyba',
                                'training' => 'Mokymai',
                                'pub' => 'PUB',
                            ])
                            ->required()
                            ->native(false)
                            ->helperText(fn (): string => $this->environmentHelperText()),

                        Actions::make([
                            $this->fetchEsveikataDoctorsAction(),
                        ])
                            ->verticallyAlignEnd(),

                        Textarea::make('private_key')
                            ->label('Privatus raktas')
                            ->rows(8)
                            ->columnSpanFull()
                            ->placeholder(fn (): string => CompanySetting::savedPrivateKeyLabel() ?? '')
                            ->helperText(fn (): string => CompanySetting::savedPrivateKeyLabel()
                                ? CompanySetting::savedPrivateKeyLabel().'. Naujas PEM pakeis dabartinį raktą. Tuščias laukas palieka jau išsaugotą raktą.'
                                : 'PEM raktas ESPBI užklausoms pasirašyti. Rakto dar nėra.')
                            ->rule('regex:/BEGIN (?:RSA |EC )?PRIVATE KEY/'),
                    ])
                    ->columns(2),
            ])
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([
                    EmbeddedSchema::make('form'),
                ])
                    ->id('settings-form')
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')
                                ->label('Išsaugoti')
                                ->submit('save'),
                        ]),
                    ]),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $setting = CompanySetting::query()->first() ?? new CompanySetting;

        if (blank($data['private_key'] ?? null)) {
            unset($data['private_key']);
        } else {
            $data['private_key'] = trim($data['private_key']);
            $data['private_key_saved_at'] = now();
        }

        if (blank($data['sms_gateway_key'] ?? null)) {
            unset($data['sms_gateway_key']);
        } else {
            $data['sms_gateway_key'] = trim($data['sms_gateway_key']);
        }

        if (blank($data['resend_api_key'] ?? null)) {
            unset($data['resend_api_key']);
        } else {
            $data['resend_api_key'] = trim($data['resend_api_key']);
        }

        $setting->fill($data);
        $setting->save();

        $this->form->fill([
            ...$setting->only(['name', 'jar', 'organization_id', 'ipr_reception_id', 'specialty_codes', 'environment', 'espbi_enabled', 'sms_enabled', 'calendar_slot_minutes', 'mail_from_address', 'mail_from_name']),
            'sms_gateway_key' => null,
            'private_key' => null,
            'resend_api_key' => null,
        ]);

        Notification::make()
            ->title('Nustatymai išsaugoti')
            ->success()
            ->send();

        $this->redirect(static::getUrl());
    }

    public function fetchEsveikataDoctorsAction(): Action
    {
        return Action::make('fetchEsveikataDoctors')
            ->label('Gauti gydytojus iš e.sveikatos')
            ->icon('heroicon-o-arrow-down-tray')
            ->visible(fn (): bool => PanelAccess::role() === UserRole::Admin && CompanySetting::espbiEnabled())
            ->modalHeading(fn (): string => 'Gydytojai iš e.sveikatos · '.EspbiClient::environmentLabel())
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Uždaryti')
            ->modalContent(fn (): View => $this->esveikataDoctorsModal());
    }

    private function environmentHelperText(): string
    {
        $setting = CompanySetting::query()->first();
        $environment = (string) ($setting->environment ?? 'production');
        $organization = trim((string) ($setting->organization_id ?? ''));
        $department = EspbiClient::departmentForEnvironment($environment, $organization);

        return 'Gydytojai imami iš išsaugotos aplinkos '.EspbiClient::environmentLabel($environment).', padalinys '.$department.'. Pakeitus aplinką, pirmiausia išsaugokite.';
    }

    private function esveikataDoctorsModal(): View
    {
        $rows = [];
        $error = '';

        try {
            set_time_limit(180);
            $rows = app(EsveikataDoctors::class)->list();
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        } catch (Throwable) {
            $error = 'Gydytojų sąrašo gauti nepavyko.';
        }

        return view('filament.pages.esveikata-practitioners', [
            'environment' => EspbiClient::environmentLabel(),
            'rows' => $rows,
            'error' => $error,
        ]);
    }
}
