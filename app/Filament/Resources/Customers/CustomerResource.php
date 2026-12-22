<?php

namespace App\Filament\Resources\Customers;

use App\Enums\CustomerStatus;
use App\Enums\UserRole;
use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Visits\VisitResource;
use App\Models\Customer;
use App\Models\User;
use App\Support\PanelAccess;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;

class CustomerResource extends Resource
{
    use AuthorizesArea;

    protected static function accessArea(): string
    {
        return 'patients';
    }

    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'Pacientai';

    protected static ?string $modelLabel = 'Pacientas';

    protected static ?string $pluralModelLabel = 'Pacientai';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        return number_format(Customer::query()->count(), 0, ',', ' ');
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'gray';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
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
                    ->maxLength(60)
                    ->visible(fn (): bool => PanelAccess::seesPhones()),

                TextInput::make('email')
                    ->label('El. paštas')
                    ->email()
                    ->maxLength(255),

                DatePicker::make('birthdate')
                    ->label('Gimimo data')
                    ->native(false)
                    ->displayFormat('Y-m-d'),

                TextInput::make('personal_code')
                    ->label('Asmens kodas')
                    ->maxLength(11)
                    ->rules(['nullable', 'digits:11']),

                Select::make('status')
                    ->label('Būsena')
                    ->options(CustomerStatus::class)
                    ->default(CustomerStatus::Active)
                    ->required()
                    ->native(false),

                Toggle::make('accept_sms')
                    ->label('Sutinka gauti SMS'),

                Toggle::make('accept_email')
                    ->label('Sutinka gauti el. paštą'),

                Textarea::make('comment')
                    ->label('Komentaras')
                    ->rows(4)
                    ->columnSpanFull(),

                DatePicker::make('reminder_on')
                    ->label('Priminimo data')
                    ->native(false)
                    ->displayFormat('Y-m-d'),

                Select::make('reminder_doctor_id')
                    ->label('Priminimo gydytojas')
                    ->options(fn (Get $get): array => User::doctorChoices(false, $get('reminder_doctor_id')))
                    ->searchable()
                    ->preload()
                    ->native(false)
                    ->placeholder('Nenurodytas'),

                Textarea::make('reminder')
                    ->label('Priminimas')
                    ->rows(3)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(null)
            ->columns([
                static::doubleClickColumn('name', 'text')
                    ->label('Vardas')
                    ->searchable()
                    ->sortable(),

                static::doubleClickColumn('surname', 'text')
                    ->label('Pavardė')
                    ->viewData(['bold' => true])
                    ->searchable()
                    ->sortable(),

                TextColumn::make('past_visits_count')
                    ->label('Buvę')
                    ->badge()
                    ->alignCenter()
                    ->sortable()
                    ->extraCellAttributes(['class' => 'visit-count-past'])
                    ->url(fn (Customer $record): string => static::visitsUrl($record, 'past')),

                TextColumn::make('future_visits_count')
                    ->label('Būsimi')
                    ->badge()
                    ->alignCenter()
                    ->sortable()
                    ->extraCellAttributes(fn (Customer $record): array => [
                        'class' => (int) $record->future_visits_count > 0 ? 'visit-count-future' : 'visit-count-empty',
                    ])
                    ->url(fn (Customer $record): string => static::visitsUrl($record, 'future')),

                static::doubleClickColumn('phone', 'tel')
                    ->label('Telefonas')
                    ->searchable()
                    ->visible(fn (): bool => PanelAccess::seesPhones()),

                static::doubleClickColumn('email', 'email')
                    ->label('El. paštas')
                    ->searchable()
                    ->toggleable(),

                static::doubleClickColumn('birthdate', 'date')
                    ->label('Gimimo data')
                    ->sortable(),

                static::doubleClickColumn('status', 'select')
                    ->label('Būsena')
                    ->sortable(),

                static::doubleClickColumn('accept_sms', 'boolean')
                    ->label('SMS'),

                static::doubleClickColumn('accept_email', 'boolean')
                    ->label('El. laiškai')
                    ->toggleable(),

                static::doubleClickColumn('comment', 'textarea')
                    ->label('Komentaras')
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label('Sukurta')
                    ->dateTime('Y-m-d H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label('Atnaujinta')
                    ->dateTime('Y-m-d H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Būsena')
                    ->options(CustomerStatus::class)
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
            ->recordClasses(fn (Customer $record): ?string => $record->trashed() ? 'customer-row-deleted' : null)
            ->defaultSort('surname')
            ->recordActions([
                EditAction::make()
                    ->hidden(fn (Customer $record): bool => $record->trashed()),
                DeleteAction::make()
                    ->hidden(fn (Customer $record): bool => $record->trashed())
                    ->before(function (DeleteAction $action, Customer $record): void {
                        if (! $record->hasActiveVisits()) {
                            return;
                        }

                        Notification::make()
                            ->title('Paciento negalima ištrinti, nes jis turi vizitų.')
                            ->danger()
                            ->send();

                        $action->cancel();
                    }),
                RestoreAction::make()
                    ->label('Atkurti')
                    ->modalHeading('Atkurti pacientą?')
                    ->modalDescription('Pacientas vėl bus matomas sąraše ir paieškoje.')
                    ->modalSubmitActionLabel('Atkurti')
                    ->modalCancelActionLabel('Grįžti')
                    ->visible(fn (Customer $record): bool => static::viewerIsAdmin() && $record->trashed()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records): void {
                            if ($records->contains(fn (Customer $record): bool => $record->hasActiveVisits())) {
                                Notification::make()
                                    ->title('Kai kurių pacientų negalima ištrinti, nes jie turi vizitų.')
                                    ->danger()
                                    ->send();

                                $action->cancel();
                            }
                        }),
                ]),
            ]);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof Customer && ! $record->trashed();
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof Customer && ! $record->trashed();
    }

    public static function canRestore(Model $record): bool
    {
        return static::viewerIsAdmin()
            && $record instanceof Customer
            && $record->trashed();
    }

    private static function viewerIsAdmin(): bool
    {
        return PanelAccess::role() === UserRole::Admin;
    }

    public static function getEloquentQuery(): Builder
    {
        $now = now();

        return parent::getEloquentQuery()->withCount([
            'visits as past_visits_count' => fn (Builder $query): Builder => $query->where('visit_starts', '<', $now),
            'visits as future_visits_count' => fn (Builder $query): Builder => $query->where('visit_starts', '>=', $now),
        ]);
    }

    protected static function visitsUrl(Customer $customer, string $scope): string
    {
        return VisitResource::getUrl('index', [
            'filters' => [
                'customer_id' => ['value' => $customer->getKey()],
                'visit_date' => ['scope' => $scope],
            ],
        ]);
    }

    protected static function doubleClickColumn(string $name, string $editor): TextColumn
    {
        return TextColumn::make($name)
            ->view('filament.tables.columns.double-click')
            ->viewData([
                'editor' => $editor,
                'options' => $editor === 'select'
                    ? collect(CustomerStatus::cases())->mapWithKeys(
                        fn (CustomerStatus $status): array => [$status->value => $status->getLabel()],
                    )->all()
                    : [],
                'colors' => $editor === 'select'
                    ? collect(CustomerStatus::cases())->mapWithKeys(
                        fn (CustomerStatus $status): array => [$status->value => $status->getColor()],
                    )->all()
                    : [],
            ])
            ->disabledClick();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'create' => CreateCustomer::route('/create'),
            'edit' => EditCustomer::route('/{record}/edit'),
        ];
    }
}
