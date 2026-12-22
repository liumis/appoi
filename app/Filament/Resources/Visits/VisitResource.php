<?php

namespace App\Filament\Resources\Visits;

use App\Enums\CustomerInformed;
use App\Enums\CustomerStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Forms\EspbiVisit;
use App\Filament\Forms\InlineCustomer;
use App\Filament\Resources\Visits\Pages\CreateVisit;
use App\Filament\Resources\Visits\Pages\EditVisit;
use App\Filament\Resources\Visits\Pages\ListVisits;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Support\PanelAccess;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use UnitEnum;

class VisitResource extends Resource
{
    use AuthorizesArea;

    protected static function accessArea(): string
    {
        return 'visits';
    }

    protected static ?string $model = Visit::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationLabel = 'Vizitai';

    protected static ?string $modelLabel = 'Vizitas';

    protected static ?string $pluralModelLabel = 'Vizitai';

    protected static string|UnitEnum|null $navigationGroup = 'Vizitai';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        return number_format(
            static::getEloquentQuery()->where('visit_starts', '>=', now())->count(),
            0,
            ',',
            ' ',
        );
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'gray';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                EspbiVisit::wrap([
                    self::userSelect('cabinet_id', 'cabinet', 'Kabinetas'),
                    self::userSelect('doctor_id', 'doctor', 'Gydytojas'),

                    ...InlineCustomer::fields(),

                    Select::make('visit_type_id')
                        ->label('Vizito tipas')
                        ->relationship('visitType', 'name')
                        ->searchable()
                        ->preload()
                        ->required()
                        ->native(false),

                    DateTimePicker::make('visit_starts')
                        ->label('Pradžia')
                        ->seconds(false)
                        ->live()
                        ->native(false)
                        ->required(),

                    DateTimePicker::make('visit_ends')
                        ->label('Pabaiga')
                        ->seconds(false)
                        ->native(false)
                        ->required()
                        ->after('visit_starts'),

                    Select::make('customer_informed')
                        ->label('Patvirtinimas')
                        ->options(CustomerInformed::class)
                        ->native(false),

                    Toggle::make('arrived')
                        ->label('Atvyko')
                        ->default(false),

                    Textarea::make('comment')
                        ->label('Komentaras')
                        ->rows(4)
                        ->columnSpanFull(),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('visit_starts')
                    ->label('Pradžia')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),

                TextColumn::make('visit_ends')
                    ->label('Pabaiga')
                    ->dateTime('Y-m-d H:i')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('customer.name')
                    ->label('Pacientas')
                    ->weight(FontWeight::Bold)
                    ->formatStateUsing(fn (Visit $record): string => $record->customer?->displayName() ?? '—')
                    ->searchable(query: function (Builder $query, string $search): void {
                        $query->whereHas('customer', function (Builder $query) use ($search): void {
                            $query
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('surname', 'like', "%{$search}%");
                        });
                    }),

                TextColumn::make('doctor.name')
                    ->label('Gydytojas')
                    ->formatStateUsing(fn (Visit $record): string => $record->doctor?->listedName() ?? '—')
                    ->toggleable(),

                TextColumn::make('cabinet.name')
                    ->label('Kabinetas')
                    ->formatStateUsing(fn (Visit $record): string => $record->cabinet?->listedName() ?? '—')
                    ->toggleable(),

                TextColumn::make('visitType.name')
                    ->label('Tipas')
                    ->badge()
                    ->toggleable(),

                TextColumn::make('customer_informed')
                    ->label('Patvirtinimas')
                    ->badge()
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('comment')
                    ->label('Komentaras')
                    ->view('filament.tables.columns.double-click')
                    ->viewData([
                        'editor' => 'textarea',
                        'method' => 'saveVisitComment',
                    ])
                    ->disabledClick()
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label('Sukurta')
                    ->dateTime('Y-m-d H:i')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label('Redaguota')
                    ->dateTime('Y-m-d H:i')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('visit_date')
                    ->label('Data')
                    ->schema([
                        DatePicker::make('from')
                            ->label('Nuo')
                            ->native(false),
                        DatePicker::make('until')
                            ->label('Iki')
                            ->native(false),
                        Checkbox::make('show_history')
                            ->label('Rodyti istorinius duomenis'),
                        Hidden::make('scope'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        if (($data['scope'] ?? null) === 'past') {
                            return $query->where('visit_starts', '<', now());
                        }

                        if (($data['scope'] ?? null) === 'future' && ! ($data['show_history'] ?? false)) {
                            return $query->where('visit_starts', '>=', now());
                        }

                        return $query
                            ->when(
                                $data['from'] ?? null,
                                fn (Builder $query, string $date): Builder => $query->whereDate('visit_starts', '>=', $date),
                            )
                            ->when(
                                $data['until'] ?? null,
                                fn (Builder $query, string $date): Builder => $query->whereDate('visit_starts', '<=', $date),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        if (($data['scope'] ?? null) === 'past') {
                            return ['scope' => Indicator::make('Iki '.now()->format('Y-m-d H:i'))];
                        }

                        $indicators = [];

                        if (($data['scope'] ?? null) === 'future' && ! ($data['show_history'] ?? false)) {
                            $indicators['scope'] = Indicator::make('Tik būsimi');
                        }

                        if ($data['show_history'] ?? false) {
                            $indicators['show_history'] = Indicator::make('Istoriniai');
                        }

                        if (filled($data['from'] ?? null)) {
                            $indicators['from'] = Indicator::make('Nuo '.$data['from']);
                        }

                        if (filled($data['until'] ?? null)) {
                            $indicators['until'] = Indicator::make('Iki '.$data['until']);
                        }

                        return $indicators;
                    }),

                Filter::make('cabinet_id')
                    ->label('Kabinetas')
                    ->schema([
                        Select::make('value')
                            ->label('Kabinetas')
                            ->placeholder('Visi')
                            ->multiple()
                            ->options(fn (Get $get): array => self::roomFilterOptions((bool) $get('show_archived')))
                            ->key(fn (Get $get): string => $get('show_archived') ? 'visit-filter-rooms-archived' : 'visit-filter-rooms')
                            ->searchable()
                            ->preload()
                            ->native(false),

                        Checkbox::make('show_archived')
                            ->label('Rodyti archyvuotus')
                            ->live()
                            ->afterStateUpdated(function (Get $get, Set $set, mixed $state): void {
                                if ($state || blank($get('value'))) {
                                    return;
                                }

                                $selected = collect(self::selectedIds($get('value')));
                                $archived = User::query()
                                    ->whereKey($selected->all())
                                    ->where('status', UserStatus::Archived->value)
                                    ->pluck('id')
                                    ->map(fn (mixed $id): string => (string) $id);
                                $remaining = $selected
                                    ->reject(fn (mixed $id): bool => $archived->contains((string) $id))
                                    ->values()
                                    ->all();

                                if (count($remaining) !== $selected->count()) {
                                    $set('value', $remaining === [] ? null : $remaining);
                                }
                            }),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $ids = self::selectedIds($data['value'] ?? null);

                        return $query->when(
                            $ids !== [],
                            fn (Builder $query): Builder => $query->whereIn('cabinet_id', $ids),
                        );
                    })
                    ->indicateUsing(function (array $data): array {
                        $ids = self::selectedIds($data['value'] ?? null);

                        if ($ids === []) {
                            return [];
                        }

                        $names = User::query()
                            ->whereKey($ids)
                            ->get()
                            ->map(fn (User $user): string => $user->listedName() ?: '—')
                            ->implode(', ');

                        return filled($names) ? ['value' => Indicator::make($names)] : [];
                    }),

                Filter::make('customer_id')
                    ->label('Pacientas')
                    ->schema([
                        Select::make('value')
                            ->label('Pacientas')
                            ->placeholder('Visi')
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search, Get $get): array => self::customerFilterOptions((bool) $get('show_archived'), $search))
                            ->getOptionLabelUsing(fn (mixed $value): ?string => filled($value) ? Customer::query()->find($value)?->displayName() : null)
                            ->key(fn (Get $get): string => $get('show_archived') ? 'visit-filter-customers-archived' : 'visit-filter-customers')
                            ->native(false),

                        Checkbox::make('show_archived')
                            ->label('Rodyti archyvuotus')
                            ->live()
                            ->afterStateUpdated(function (Get $get, Set $set, mixed $state): void {
                                if ($state || blank($get('value'))) {
                                    return;
                                }

                                $archived = Customer::query()
                                    ->whereKey($get('value'))
                                    ->where('status', CustomerStatus::Archived)
                                    ->exists();

                                if ($archived) {
                                    $set('value', null);
                                }
                            }),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $query): Builder => $query->where('customer_id', $data['value']),
                    ))
                    ->indicateUsing(function (array $data): array {
                        if (blank($data['value'] ?? null)) {
                            return [];
                        }

                        $name = Customer::query()->find($data['value'])?->displayName();

                        return filled($name) ? ['value' => Indicator::make($name)] : [];
                    }),

                Filter::make('doctor_id')
                    ->label('Gydytojas')
                    ->visible(fn (): bool => PanelAccess::forcedDoctorId() === null)
                    ->schema([
                        Select::make('value')
                            ->label('Gydytojas')
                            ->placeholder('Visi')
                            ->multiple()
                            ->options(fn (Get $get): array => self::doctorFilterOptions((bool) $get('show_archived')))
                            ->key(fn (Get $get): string => $get('show_archived') ? 'visit-filter-doctors-archived' : 'visit-filter-doctors')
                            ->searchable()
                            ->preload()
                            ->native(false),

                        Checkbox::make('show_archived')
                            ->label('Rodyti archyvuotus')
                            ->default(false)
                            ->live()
                            ->afterStateUpdated(function (Get $get, Set $set, mixed $state): void {
                                if ($state || blank($get('value'))) {
                                    return;
                                }

                                $selected = collect(self::selectedIds($get('value')));
                                $archived = User::query()
                                    ->whereKey($selected->all())
                                    ->where('status', UserStatus::Archived->value)
                                    ->pluck('id')
                                    ->map(fn (mixed $id): string => (string) $id);
                                $remaining = $selected
                                    ->reject(fn (mixed $id): bool => $archived->contains((string) $id))
                                    ->values()
                                    ->all();

                                if (count($remaining) !== $selected->count()) {
                                    $set('value', $remaining === [] ? null : $remaining);
                                }
                            }),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $ids = self::selectedIds($data['value'] ?? null);

                        return $query->when(
                            $ids !== [],
                            fn (Builder $query): Builder => $query->whereIn('doctor_id', $ids),
                        );
                    })
                    ->indicateUsing(function (array $data): array {
                        $ids = self::selectedIds($data['value'] ?? null);

                        if ($ids === []) {
                            return [];
                        }

                        $names = User::query()
                            ->whereKey($ids)
                            ->get()
                            ->map(fn (User $user): string => $user->listedName() ?: '—')
                            ->implode(', ');

                        return filled($names) ? ['value' => Indicator::make($names)] : [];
                    }),

                SelectFilter::make('visit_type_id')
                    ->label('Tipas')
                    ->relationship('visitType', 'name')
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->native(false),

                SelectFilter::make('customer_informed')
                    ->label('Patvirtinimas')
                    ->options(CustomerInformed::class)
                    ->native(false),

                Filter::make('trashed')
                    ->label('Rodyti ištrintus')
                    ->visible(fn (): bool => static::viewerIsAdmin())
                    ->baseQuery(fn (Builder $query): Builder => $query->withoutGlobalScopes([
                        SoftDeletingScope::class,
                    ])),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(4)
            ->deferFilters(false)
            ->recordClasses(function (Visit $record): ?string {
                $classes = [];

                if ($record->visit_starts?->lt(now())) {
                    $classes[] = 'visit-past';
                }

                if ($record->trashed()) {
                    $classes[] = 'visit-row-deleted';
                }

                return $classes === [] ? null : implode(' ', $classes);
            })
            ->defaultSort('visit_starts', 'desc')
            ->recordActions([
                EditAction::make()
                    ->hidden(fn (Visit $record): bool => $record->trashed()),
                DeleteAction::make()
                    ->hidden(fn (Visit $record): bool => $record->trashed()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof Visit && ! $record->trashed();
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof Visit && ! $record->trashed();
    }

    private static function viewerIsAdmin(): bool
    {
        return PanelAccess::role() === UserRole::Admin;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->forCurrentUser()
            ->with(['customer', 'doctor', 'cabinet', 'author', 'visitType']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVisits::route('/'),
            'create' => CreateVisit::route('/create'),
            'edit' => EditVisit::route('/{record}/edit'),
        ];
    }

    /**
     * @return list<int|string>
     */
    private static function selectedIds(mixed $value): array
    {
        return collect(Arr::wrap($value))
            ->filter(fn (mixed $id): bool => filled($id))
            ->values()
            ->all();
    }

    /**
     * @return array<int|string, string>
     */
    private static function customerFilterOptions(bool $showArchived, string $search): array
    {
        $like = '%'.$search.'%';

        return Customer::query()
            ->visibleForChoice($showArchived)
            ->where(function (Builder $query) use ($like): void {
                $query->where('name', 'like', $like)
                    ->orWhere('surname', 'like', $like)
                    ->orWhere('phone', 'like', $like);
            })
            ->orderBy('surname')
            ->orderBy('name')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (Customer $customer): array => [$customer->id => $customer->displayName()])
            ->all();
    }

    /**
     * @return array<int|string, string>
     */
    private static function roomFilterOptions(bool $showArchived): array
    {
        return User::query()
            ->whereJsonContains('roles', UserRole::Room->value)
            ->exceptAdministrators()
            ->when(
                ! $showArchived,
                fn (Builder $query): Builder => $query->where('status', '!=', UserStatus::Archived->value),
            )
            ->ordered()
            ->get()
            ->mapWithKeys(fn (User $user): array => [$user->id => $user->listedName() ?: '—'])
            ->all();
    }

    /**
     * @return array<int|string, string>
     */
    private static function doctorFilterOptions(bool $showArchived): array
    {
        return User::query()
            ->whereJsonContains('roles', UserRole::Doctor->value)
            ->forDoctorList($showArchived)
            ->ordered()
            ->get()
            ->mapWithKeys(fn (User $user): array => [$user->id => $user->listedName() ?: '—'])
            ->all();
    }

    private static function userSelect(string $field, string $relationship, string $label): Select
    {
        return Select::make($field)
            ->label($label)
            ->key(function (Get $get) use ($field): string {
                if ($field !== 'doctor_id') {
                    return $field;
                }

                $starts = filled($get('visit_starts'))
                    ? Carbon::parse($get('visit_starts'))->timezone(config('app.timezone'))
                    : null;

                return User::isUpcomingVisit($starts) ? 'visit-doctor-upcoming' : 'visit-doctor-past';
            })
            ->relationship(
                $relationship,
                'name',
                function (Builder $query, Get $get, ?Visit $record) use ($field): Builder {
                    $query->ordered();

                    if ($field !== 'doctor_id') {
                        return $query->exceptAdministrators();
                    }

                    $starts = filled($get('visit_starts'))
                        ? Carbon::parse($get('visit_starts'))->timezone(config('app.timezone'))
                        : null;

                    return $query->forVisitChoice($starts, $record?->exists ? $record->doctor_id : null);
                },
            )
            ->getOptionLabelFromRecordUsing(fn (User $record): string => $record->listedName() ?: '—')
            ->searchable(['name', 'surname'])
            ->preload()
            ->required()
            ->native(false)
            ->default(fn (): ?int => $field === 'doctor_id' ? PanelAccess::forcedDoctorId() : PanelAccess::defaultCabinetId())
            ->disabled(fn (): bool => $field === 'doctor_id' && PanelAccess::forcedDoctorId() !== null)
            ->dehydrated();
    }
}
