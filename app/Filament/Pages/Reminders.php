<?php

namespace App\Filament\Pages;

use App\Enums\CustomerStatus;
use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Pages\Concerns\ManagesVisits;
use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Customer;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class Reminders extends Page implements HasTable
{
    use AuthorizesArea;
    use InteractsWithTable;
    use ManagesVisits;

    protected static function accessArea(): string
    {
        return 'clinic';
    }

    protected static ?string $slug = 'reminders';

    protected static ?string $title = 'Priminimai';

    protected static ?string $navigationLabel = 'Priminimai';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.reminders';

    public function rendering(): void
    {
        if (filled(data_get($this->tableFilters, 'reminder_on.until'))) {
            return;
        }

        data_set($this->tableFilters, 'reminder_on.until', static::defaultUntil()->toDateString());
    }

    public static function getNavigationBadge(): ?string
    {
        return number_format(static::reminderQuery()->count(), 0, ',', ' ');
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'gray';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(static::reminderQuery()->with('reminderDoctor'))
            ->recordClasses(fn (Customer $record): ?string => static::isOverdue($record->reminder_on) ? 'reminder-overdue' : null)
            ->columns([
                TextColumn::make('surname')
                    ->label('Pacientas')
                    ->formatStateUsing(fn (Customer $record): string => $record->displayName())
                    ->searchable(['name', 'surname'])
                    ->weight(FontWeight::Bold)
                    ->sortable(),

                TextColumn::make('phone')
                    ->label('Telefonas')
                    ->searchable()
                    ->placeholder('—'),

                TextColumn::make('reminderDoctor.name')
                    ->label('Gydytojas')
                    ->formatStateUsing(fn (Customer $record): string => $record->reminderDoctor?->listedName() ?: '—')
                    ->placeholder('—'),

                TextColumn::make('reminder_on')
                    ->label('Data')
                    ->date('Y-m-d')
                    ->sortable()
                    ->color(fn (Customer $record): ?string => static::dateColor($record->reminder_on))
                    ->extraCellAttributes(fn (Customer $record): array => static::isOverdue($record->reminder_on)
                        ? ['class' => 'reminder-overdue-date']
                        : []),

                TextColumn::make('reminder')
                    ->label('Komentaras')
                    ->searchable()
                    ->wrap()
                    ->placeholder('—'),
            ])
            ->recordUrl(fn (Customer $record): string => CustomerResource::getUrl('edit', ['record' => $record]))
            ->recordActions([
                Action::make('register')
                    ->label('Registruoti')
                    ->icon('heroicon-o-calendar-days')
                    ->iconButton()
                    ->tooltip('Registruoti')
                    ->action(function (Customer $record): void {
                        $this->replaceMountedAction('createVisit', [
                            'customer' => $record->id,
                            'doctor' => $record->reminder_doctor_id,
                        ]);
                    }),

                Action::make('edit')
                    ->label('Keisti')
                    ->icon('heroicon-o-pencil-square')
                    ->iconButton()
                    ->tooltip('Keisti')
                    ->modalHeading('Priminimas')
                    ->modalSubmitActionLabel('Išsaugoti')
                    ->modalCancelActionLabel('Atšaukti')
                    ->fillForm(fn (Customer $record): array => [
                        'reminder_on' => $record->reminder_on?->toDateString(),
                        'reminder_doctor_id' => $record->reminder_doctor_id,
                        'reminder' => $record->reminder,
                    ])
                    ->schema([
                        DatePicker::make('reminder_on')
                            ->label('Data')
                            ->native(false)
                            ->displayFormat('Y-m-d')
                            ->required(),

                        Select::make('reminder_doctor_id')
                            ->label('Gydytojas')
                            ->options(fn (Get $get): array => User::doctorChoices(false, $get('reminder_doctor_id')))
                            ->searchable()
                            ->preload()
                            ->native(false)
                            ->placeholder('Nenurodytas'),

                        Textarea::make('reminder')
                            ->label('Tekstas')
                            ->rows(4)
                            ->maxLength(5000),
                    ])
                    ->action(function (Customer $record, array $data): void {
                        $text = is_string($data['reminder'] ?? null) ? trim($data['reminder']) : null;

                        $record->update([
                            'reminder_on' => $data['reminder_on'],
                            'reminder_doctor_id' => filled($data['reminder_doctor_id'] ?? null) ? $data['reminder_doctor_id'] : null,
                            'reminder' => filled($text) ? $text : null,
                        ]);
                    }),

                Action::make('clear')
                    ->label('Nuimti')
                    ->icon('heroicon-o-x-mark')
                    ->iconButton()
                    ->tooltip('Nuimti')
                    ->requiresConfirmation()
                    ->modalHeading('Nuimti priminimą?')
                    ->modalDescription('Pacientas liks, dings tik priminimo data, gydytojas ir tekstas.')
                    ->modalSubmitActionLabel('Nuimti')
                    ->modalCancelActionLabel('Atšaukti')
                    ->action(function (Customer $record): void {
                        $record->update([
                            'reminder_on' => null,
                            'reminder_doctor_id' => null,
                            'reminder' => null,
                        ]);
                    }),
            ])
            ->filters([
                Filter::make('period')
                    ->label('Greitieji filtrai')
                    ->columnSpanFull()
                    ->schema([
                        ToggleButtons::make('value')
                            ->hiddenLabel()
                            ->options([
                                'overdue' => 'Vėluojantys',
                                'today' => 'Šiandienos',
                                'week' => 'Šios savaitės',
                                'month' => 'Šio mėnesio',
                            ])
                            ->inline()
                            ->extraAttributes(['class' => 'reminder-quick-filters']),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => static::applyPeriod($query, $data['value'] ?? null))
                    ->indicateUsing(function (array $data): array {
                        $label = static::periodLabels()[$data['value'] ?? ''] ?? null;

                        return filled($label) ? [Indicator::make($label)] : [];
                    }),

                Filter::make('customer_id')
                    ->label('Pacientas')
                    ->schema([
                        Select::make('value')
                            ->label('Pacientas')
                            ->placeholder('Visi')
                            ->searchable()
                            ->getSearchResultsUsing(function (string $search): array {
                                $like = '%'.$search.'%';

                                return static::reminderQuery()
                                    ->where(function (Builder $query) use ($like): void {
                                        $query->where('name', 'like', $like)
                                            ->orWhere('surname', 'like', $like);
                                    })
                                    ->orderBy('surname')
                                    ->orderBy('name')
                                    ->limit(50)
                                    ->get()
                                    ->mapWithKeys(fn (Customer $customer): array => [$customer->id => $customer->displayName()])
                                    ->all();
                            })
                            ->getOptionLabelUsing(fn (mixed $value): ?string => filled($value) ? Customer::query()->find($value)?->displayName() : null)
                            ->native(false),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $query): Builder => $query->whereKey($data['value']),
                    ))
                    ->indicateUsing(function (array $data): array {
                        if (blank($data['value'] ?? null)) {
                            return [];
                        }

                        $name = Customer::query()->find($data['value'])?->displayName();

                        return filled($name) ? [Indicator::make($name)] : [];
                    }),

                Filter::make('reminder_doctor_id')
                    ->label('Gydytojas')
                    ->schema([
                        Select::make('value')
                            ->label('Gydytojas')
                            ->placeholder('Visi')
                            ->options(fn (Get $get): array => User::doctorChoices((bool) $get('show_inactive')))
                            ->searchable()
                            ->preload()
                            ->native(false),

                        Checkbox::make('show_inactive')
                            ->label('Rodyti archyvuotus')
                            ->live()
                            ->default(false)
                            ->afterStateUpdated(function (Get $get, Set $set, mixed $state): void {
                                if ($state || blank($get('value'))) {
                                    return;
                                }

                                $active = User::doctorChoices(false);

                                if (! array_key_exists($get('value'), $active) && ! array_key_exists((int) $get('value'), $active)) {
                                    $set('value', null);
                                }
                            }),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $query): Builder => $query->where('reminder_doctor_id', $data['value']),
                    ))
                    ->indicateUsing(function (array $data): array {
                        if (blank($data['value'] ?? null)) {
                            return [];
                        }

                        $name = User::query()->find($data['value'])?->listedName();

                        return filled($name) ? [Indicator::make($name)] : [];
                    }),

                Filter::make('reminder_on')
                    ->label('Data')
                    ->columns(2)
                    ->resetState(fn (): array => [
                        'until' => static::defaultUntil()->toDateString(),
                    ])
                    ->schema([
                        DatePicker::make('from')
                            ->label('Nuo')
                            ->native(false)
                            ->displayFormat('Y-m-d'),
                        DatePicker::make('until')
                            ->label('Iki')
                            ->native(false)
                            ->displayFormat('Y-m-d')
                            ->default(fn (): string => static::defaultUntil()->toDateString()),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                filled($data['from'] ?? null),
                                fn (Builder $query): Builder => $query->whereDate('reminder_on', '>=', $data['from']),
                            )
                            ->when(
                                filled($data['until'] ?? null),
                                fn (Builder $query): Builder => $query->whereDate('reminder_on', '<=', $data['until']),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if (filled($data['from'] ?? null)) {
                            $indicators['from'] = Indicator::make('Nuo '.$data['from']);
                        }

                        if (filled($data['until'] ?? null)) {
                            $indicators['until'] = Indicator::make('Iki '.$data['until']);
                        }

                        return $indicators;
                    }),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(2)
            ->deferFilters(false)
            ->defaultSort('reminder_on')
            ->emptyStateHeading('Priminimų nėra')
            ->paginated([25, 50, 100]);
    }

    private static function defaultUntil(): Carbon
    {
        return now()->addMonths(3)->startOfDay();
    }

    /**
     * @return array<string, string>
     */
    private static function periodLabels(): array
    {
        return [
            'overdue' => 'Vėluojantys',
            'today' => 'Šiandienos',
            'week' => 'Šios savaitės',
            'month' => 'Šio mėnesio',
        ];
    }

    private static function applyPeriod(Builder $query, mixed $period): Builder
    {
        return match ($period) {
            'overdue' => $query->whereDate('reminder_on', '<', today()),
            'today' => $query->whereDate('reminder_on', today()),
            'week' => $query
                ->whereDate('reminder_on', '>=', now()->startOfWeek(Carbon::MONDAY)->toDateString())
                ->whereDate('reminder_on', '<=', now()->endOfWeek(Carbon::SUNDAY)->toDateString()),
            'month' => $query
                ->whereDate('reminder_on', '>=', now()->startOfMonth()->toDateString())
                ->whereDate('reminder_on', '<=', now()->endOfMonth()->toDateString()),
            default => $query,
        };
    }

    private static function reminderQuery(): Builder
    {
        return Customer::query()
            ->where('status', CustomerStatus::Active)
            ->whereNotNull('reminder_on');
    }

    private static function isOverdue(?Carbon $date): bool
    {
        return $date !== null && $date->lt(today());
    }

    private static function dateColor(?Carbon $date): ?string
    {
        if ($date === null || static::isOverdue($date)) {
            return null;
        }

        return $date->isSameDay(today()) ? 'success' : 'gray';
    }
}
