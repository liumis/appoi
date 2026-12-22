<?php

namespace App\Filament\Resources\Users;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\CompanySetting;
use App\Models\User;
use App\Support\PanelAccess;
use BackedEnum;
use Closure;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use UnitEnum;

class UserResource extends Resource
{
    use AuthorizesArea;

    protected static function accessArea(): string
    {
        return 'system';
    }

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = 'Vartotojai';

    protected static ?string $modelLabel = 'Vartotojas';

    protected static ?string $pluralModelLabel = 'Vartotojai';

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('username')
                    ->label('Vartotojo vardas')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255)
                    ->alphaDash(),

                TextInput::make('email')
                    ->label('El. paštas')
                    ->email()
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255)
                    ->helperText('Naudojamas prisijungimui.'),

                Toggle::make('has_email_authentication')
                    ->label('2FA el. paštu')
                    ->default(false)
                    ->helperText('Įjungus, prisijungimui reikės 6 skaitmenų kodo, išsiųsto šiuo el. paštu. Kodas galioja 1 valandą.'),

                Textarea::make('allowed_ips')
                    ->label('Leidžiami IP')
                    ->rows(3)
                    ->columnSpanFull()
                    ->helperText('Po vieną IP eilutėje. Tuščia — galima jungtis iš bet kur, sesija galioja 1 dieną. Nurodžius IP, jungtis galima tik iš jų, o sesija galioja 365 dienas (jei nenurodyta kitaip žemiau).')
                    ->formatStateUsing(fn (mixed $state): string => is_array($state) ? implode("\n", $state) : (string) $state)
                    ->dehydrateStateUsing(function (mixed $state): ?array {
                        $ips = User::normalizeAllowedIps($state);

                        return $ips === [] ? null : $ips;
                    })
                    ->rules([
                        fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            foreach (User::ipTokens($value) as $ip) {
                                if (User::canonicalIp($ip) === null) {
                                    $fail('Neteisingas IP adresas: '.$ip);

                                    return;
                                }
                            }
                        },
                    ]),

                TextInput::make('session_days')
                    ->label('Sesijos / 2FA galiojimas (d.)')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(User::MAX_SESSION_DAYS)
                    ->placeholder('Automatiškai')
                    ->helperText('Po kiek dienų reikės prisijungti iš naujo (ir vėl įvesti 2FA kodą). Tuščia — automatiškai: 1 diena, o su leidžiamais IP — 365 dienos.'),

                Select::make('status')
                    ->label('Būsena')
                    ->options(UserStatus::class)
                    ->default(UserStatus::Active)
                    ->required()
                    ->native(false),

                TextInput::make('name')
                    ->label('Vardas')
                    ->required()
                    ->maxLength(255),

                TextInput::make('surname')
                    ->label('Pavardė')
                    ->maxLength(255),

                TextInput::make('phone')
                    ->label('Telefonas')
                    ->tel()
                    ->maxLength(50),

                TextInput::make('position')
                    ->label('Pareigos')
                    ->maxLength(5000),

                Select::make('roles')
                    ->label('Rolės')
                    ->options(fn (): array => static::roleOptions())
                    ->multiple()
                    ->required()
                    ->live()
                    ->native(false),

                Toggle::make('espbi_enabled')
                    ->label('ESPBI')
                    ->default(false)
                    ->visible(fn (Get $get): bool => CompanySetting::espbiEnabled() && static::includesDoctor($get('roles')))
                    ->dehydrated(fn (Get $get): bool => CompanySetting::espbiEnabled() && static::includesDoctor($get('roles')))
                    ->helperText('Įjunkite tik tam gydytojui, kuris jau dirba su e.sveikata.'),

                TextInput::make('espbi_practitioner_id')
                    ->label('ESPBI numeris')
                    ->maxLength(20)
                    ->visible(fn (Get $get): bool => CompanySetting::espbiEnabled() && static::includesDoctor($get('roles')))
                    ->dehydrated(fn (Get $get): bool => CompanySetting::espbiEnabled() && static::includesDoctor($get('roles')))
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? $state : null)
                    ->rules(['nullable', 'regex:/^\d+$/'])
                    ->helperText('Įdarbinimo numeris. Reikalingas atvykimui ESPBI.'),

                TextInput::make('espbi_pin')
                    ->label('ESPBI PIN')
                    ->password()
                    ->revealable()
                    ->visible(fn (Get $get): bool => CompanySetting::espbiEnabled() && static::includesDoctor($get('roles')))
                    ->dehydrated(function (Get $get): bool {
                        if (! CompanySetting::espbiEnabled()) {
                            return false;
                        }

                        if (! static::includesDoctor($get('roles'))) {
                            return true;
                        }

                        return filled($get('espbi_pin'));
                    })
                    ->dehydrateStateUsing(function (?string $state, Get $get): ?string {
                        if (! static::includesDoctor($get('roles')) || blank($state)) {
                            return null;
                        }

                        return $state;
                    })
                    ->rules([
                        fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if (blank($value)) {
                                return;
                            }

                            if (preg_match('/^\d{4,6}$/', (string) $value) !== 1) {
                                $fail('ESPBI PIN sudaro 4–6 skaitmenis.');
                            }
                        },
                    ])
                    ->helperText(fn (string $operation): string => $operation === 'edit'
                        ? '4–6 skaitmenys. Palikite tuščią, jei nekeičiate. Saugomas užkoduotas ir vėliau neberodomas.'
                        : '4–6 skaitmenys. Reikalingas atvykimui ESPBI. Saugomas užkoduotas.'),

                ColorPicker::make('color')
                    ->label('Spalva')
                    ->hex(),

                TextInput::make('password')
                    ->label('Slaptažodis')
                    ->password()
                    ->revealable()
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->minLength(8)
                    ->maxLength(255)
                    ->helperText(fn (string $operation): ?string => $operation === 'edit'
                        ? 'Palikite tuščią, jei slaptažodžio nekeičiate.'
                        : null),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query, bool $isResolvingRecord, HasTable $livewire): Builder {
                $state = $livewire->getTableFilterState('show_archived') ?? [];

                if ($isResolvingRecord || ($state['isActive'] ?? false)) {
                    return $query;
                }

                return $query->where($query->qualifyColumn('status'), '!=', UserStatus::Archived->value);
            })
            ->columns([
                static::doubleClickColumn('username', 'text')
                    ->label('Login')
                    ->viewData(['bold' => true])
                    ->searchable()
                    ->sortable(),

                static::doubleClickColumn('name', 'text')
                    ->label('Vardas')
                    ->searchable()
                    ->sortable(),

                static::doubleClickColumn('surname', 'text')
                    ->label('Pavardė')
                    ->viewData(['bold' => true])
                    ->searchable()
                    ->sortable(),

                static::doubleClickColumn('email', 'email')
                    ->label('El. paštas')
                    ->searchable()
                    ->sortable(),

                static::doubleClickColumn('has_email_authentication', 'boolean')
                    ->label('2FA'),

                static::doubleClickColumn('allowed_ips', 'text')
                    ->label('Leidžiami IP')
                    ->state(fn (User $record): string => implode(', ', $record->allowedIpList()))
                    ->toggleable(),

                static::doubleClickColumn('phone', 'tel')
                    ->label('Telefonas')
                    ->searchable()
                    ->toggleable(),

                static::doubleClickColumn('position', 'text')
                    ->label('Pareigos')
                    ->wrap()
                    ->toggleable(),

                static::doubleClickColumn('status', 'select')
                    ->label('Būsena')
                    ->sortable(),

                TextColumn::make('roles')
                    ->label('Rolės')
                    ->badge()
                    ->placeholder('—'),

                static::doubleClickColumn('espbi_enabled', 'boolean')
                    ->label('ESPBI')
                    ->visible(fn (): bool => CompanySetting::espbiEnabled())
                    ->toggleable(),

                static::doubleClickColumn('espbi_practitioner_id', 'text')
                    ->label('ESPBI numeris')
                    ->visible(fn (): bool => CompanySetting::espbiEnabled())
                    ->toggleable(),

                ColorColumn::make('color')
                    ->label('Spalva')
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('lastSuccessfulLogin.created_at')
                    ->label('Prisijungė')
                    ->dateTime('Y-m-d H:i')
                    ->placeholder('—'),
            ])
            ->filters([
                Filter::make('show_archived')
                    ->label('Rodyti archyvuotus'),

                SelectFilter::make('status')
                    ->label('Būsena')
                    ->options(UserStatus::class)
                    ->native(false),

                SelectFilter::make('roles')
                    ->label('Rolės')
                    ->options(fn (): array => static::roleOptions())
                    ->native(false)
                    ->query(function (Builder $query, array $data): void {
                        $role = $data['value'] ?? null;

                        if (filled($role)) {
                            $query->whereJsonContains('roles', $role);
                        }
                    }),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->hidden(fn (User $record): bool => $record->is(auth()->user())),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('changeStatus')
                        ->label('Keisti būseną')
                        ->schema([
                            Select::make('status')
                                ->label('Būsena')
                                ->options(UserStatus::class)
                                ->required()
                                ->native(false),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $status = $data['status'] instanceof UserStatus
                                ? $data['status']
                                : UserStatus::from($data['status']);
                            $skippedSelf = false;

                            $records->each(function (User $user) use ($status, &$skippedSelf): void {
                                if ($user->is(auth()->user()) && $status !== UserStatus::Active) {
                                    $skippedSelf = true;

                                    return;
                                }

                                $user->update(['status' => $status]);
                            });

                            $notification = Notification::make()
                                ->title('Būsena pakeista')
                                ->success();

                            if ($skippedSelf) {
                                $notification->body('Savo būsenos neišjungėme.');
                            }

                            $notification->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    protected static function doubleClickColumn(string $name, string $editor): TextColumn
    {
        return TextColumn::make($name)
            ->view('filament.tables.columns.double-click')
            ->viewData([
                'editor' => $editor,
                'method' => 'saveUserCell',
                'options' => $editor === 'select'
                    ? collect(UserStatus::cases())->mapWithKeys(
                        fn (UserStatus $status): array => [$status->value => $status->getLabel()],
                    )->all()
                    : [],
                'colors' => $editor === 'select'
                    ? collect(UserStatus::cases())->mapWithKeys(
                        fn (UserStatus $status): array => [$status->value => $status->getColor()],
                    )->all()
                    : [],
            ])
            ->disabledClick();
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with('lastSuccessfulLogin');

        return static::viewerIsAdmin() ? $query : $query->exceptAdministrators();
    }

    /**
     * Administratorius mato kitus administratorius tik vartotojų sąraše.
     */
    private static function viewerIsAdmin(): bool
    {
        return PanelAccess::role() === UserRole::Admin;
    }

    /**
     * @return array<string, string>
     */
    public static function roleOptions(): array
    {
        $roles = array_values(array_filter(
            UserRole::cases(),
            fn (UserRole $role): bool => $role !== UserRole::Admin || static::viewerIsAdmin(),
        ));

        return collect($roles)
            ->mapWithKeys(fn (UserRole $role): array => [$role->value => $role->getLabel()])
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof User && $record->isNot(auth()->user());
    }

    public static function includesDoctor(mixed $roles): bool
    {
        if ($roles instanceof Collection) {
            $roles = $roles->all();
        }

        if (! is_array($roles)) {
            $roles = [$roles];
        }

        foreach ($roles as $role) {
            $value = $role instanceof UserRole ? $role->value : (string) $role;

            if ($value === UserRole::Doctor->value) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function pinForSave(array $data): array
    {
        if (! static::includesDoctor($data['roles'] ?? [])) {
            $data['espbi_pin'] = null;
            $data['espbi_enabled'] = false;

            return $data;
        }

        if (! filled($data['espbi_pin'] ?? null)) {
            unset($data['espbi_pin']);
        }

        return $data;
    }
}
