<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Actions\SignUnsignedDocument;
use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Forms\EspbiArrival;
use App\Filament\Forms\EspbiArrivalCode;
use App\Filament\Forms\EspbiDiagnosis;
use App\Filament\Forms\EspbiE025;
use App\Filament\Forms\EspbiPersonalCode;
use App\Filament\Forms\EspbiPrescription;
use App\Filament\Forms\EspbiReferral;
use App\Filament\Forms\TemplateSave;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Services\Espbi\CreateVisitArrival;
use App\Services\Espbi\DocumentReadiness;
use App\Services\Espbi\EspbiDocuments;
use App\Services\Espbi\PrepareVisitArrival;
use App\Services\Espbi\SignVisitDocuments;
use App\Support\PanelAccess;
use App\Support\UnsignedDocuments as UnsignedDocumentQuery;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\ArrayRecord;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Js;
use LogicException;
use Throwable;

class UnsignedDocuments extends Page implements HasTable
{
    use AuthorizesArea;
    use InteractsWithTable;

    protected static function accessArea(): string
    {
        return 'unsigned';
    }

    protected static function requiresEspbi(): bool
    {
        return true;
    }

    protected static ?string $slug = 'unsigned-documents';

    protected static ?string $title = 'Nepasirašyti dokumentai';

    protected static ?string $navigationLabel = 'Nepasirašyti dokumentai';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.pages.unsigned-documents';

    /**
     * Asmens kodai pagal pacientą. Į duomenų bazę nerašomi.
     *
     * @var array<string, string>
     */
    public array $personalCodes = [];

    public function mount(): void
    {
        $this->forgetPagePersonalCodes();
    }

    public function forgetPagePersonalCodes(): void
    {
        session()->forget(EspbiPersonalCode::CUSTOMER_SESSION_KEY);
        $this->personalCodes = [];
    }

    public function updatedPersonalCodes(mixed $value, ?string $key = null): void
    {
        if ($key === null) {
            foreach (array_keys($this->personalCodes) as $customerId) {
                $this->rememberPersonalCode((string) $customerId);
            }

            $this->syncSelectedDocuments();

            return;
        }

        $this->rememberPersonalCode($key);
        $this->syncSelectedDocuments();
    }

    private function rememberPersonalCode(string $key): void
    {
        $value = $this->personalCodes[$key] ?? '';
        $digits = substr(preg_replace('/\D+/', '', (string) $value) ?? '', 0, 11);

        if ($digits !== (string) $value) {
            $this->personalCodes[$key] = $digits;
        }
    }

    private function syncSelectedDocuments(): void
    {
        $customerIds = [];

        foreach ($this->personalCodes as $customerId => $code) {
            if (preg_match('/^\d{11}$/', (string) $code) === 1) {
                $customerIds[] = (int) $customerId;
            }
        }

        if ($customerIds === []) {
            return;
        }

        $query = clone ($this->getFilteredTableQuery() ?? $this->getTable()->getQuery());
        $keys = $query
            ->whereIn('visits.customer_id', $customerIds)
            ->get()
            ->map(fn (Visit $record): string => $this->getTableRecordKey($record))
            ->all();

        $this->selectedTableRecords = array_values(array_unique([
            ...array_map(strval(...), $this->selectedTableRecords),
            ...$keys,
        ]));

        $this->js(
            'window.appoiSelectUnsignedRows && window.appoiSelectUnsignedRows('.Js::from($this->selectedTableRecords).')'
        );
    }

    public static function getNavigationBadge(): ?string
    {
        return number_format(UnsignedDocumentQuery::count(), 0, ',', ' ');
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'gray';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => UnsignedDocumentQuery::documents()->with(['customer', 'doctor', 'cabinet']))
            ->columns([
                TextColumn::make('visit_starts')
                    ->label('Data')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),

                TextColumn::make('customer.surname')
                    ->label('Pacientas')
                    ->formatStateUsing(fn (Visit $record): string => $record->customer?->displayName() ?: '—')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('customer', function (Builder $query) use ($search): void {
                            $query->where(function (Builder $query) use ($search): void {
                                $query->where('name', 'like', "%{$search}%")
                                    ->orWhere('surname', 'like', "%{$search}%");
                            });
                        });
                    })
                    ->weight(FontWeight::Bold),

                ViewColumn::make('personal_code')
                    ->label('Asmens kodas')
                    ->view('filament.tables.columns.personal-code')
                    ->disabledClick(),

                TextColumn::make('doctor.surname')
                    ->label('Gydytojas')
                    ->formatStateUsing(fn (Visit $record): string => $record->doctor?->listedName() ?: '—'),

                TextColumn::make('document')
                    ->label('Dokumentas')
                    ->formatStateUsing(fn (string $state): string => UnsignedDocumentQuery::labels()[$state] ?? $state)
                    ->tooltip(fn (Visit $record): ?string => (string) $record->getAttribute('document') === 'arrival'
                        ? 'Paruoštas, dar nenusiųstas'
                        : DocumentReadiness::hint($record, (string) $record->getAttribute('document'))),
            ])
            ->filters($this->filters())
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(3)
            ->deferFilters(false)
            ->recordActions([
                $send = SignUnsignedDocument::make('send')
                    ->label('Nusiųsti')
                    ->icon('heroicon-o-paper-airplane')
                    ->visible(fn (Visit $record): bool => (string) $record->getAttribute('document') === 'arrival')
                    ->tooltip('Nusiųsti atvykimą')
                    ->modal(fn (Visit $record): bool => ! $this->hasPersonalCode($record) || EspbiArrivalCode::needs($record))
                    ->mountUsing(function (Visit $record): void {
                        $this->requestArrivalCodes(collect([$record]));
                    })
                    ->schema(fn (Visit $record): array => $this->arrivalSchema($record, collect([$record])))
                    ->modalHeading('Nusiųsti atvykimą')
                    ->modalDescription('Atvykimas nusiunčiamas į ESPBI. Gydytojo kodas galioja šioje sesijoje iki 20:00 arba kitos dienos 8:00.')
                    ->modalSubmitActionLabel('Nusiųsti')
                    ->action(function (Visit $record, array $data): void {
                        $personalCode = $this->personalCodeFor($record, $data);
                        $this->keepPersonalCode($record, $personalCode);

                        try {
                            EspbiArrivalCode::confirm(collect([$record]), $data);
                            app(CreateVisitArrival::class)->create($record, CreateVisitArrival::choices($record), $personalCode);
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title($exception->getMessage())
                                ->danger()
                                ->send();

                            return;
                        }

                        $this->forgetPersonalCode($record);

                        Notification::make()
                            ->title('Atvykimas nusiųstas.')
                            ->success()
                            ->send();
                    }),
                $sign = SignUnsignedDocument::make('sign')
                    ->label('Pasirašyti')
                    ->icon('heroicon-o-pencil-square')
                    ->visible(fn (Visit $record): bool => (string) $record->getAttribute('document') !== 'arrival')
                    ->tooltip(fn (Visit $record): string => DocumentReadiness::hint($record, (string) $record->getAttribute('document'))
                        ?? 'Pasirašyti')
                    ->extraAttributes(fn (Visit $record): array => [
                        'class' => 'unsigned-sign '.(DocumentReadiness::ready($record, (string) $record->getAttribute('document'))
                            ? 'unsigned-sign-ready'
                            : 'unsigned-sign-missing'),
                    ], merge: true)
                    ->modal(fn (Visit $record): bool => ! $this->hasPersonalCode($record) || EspbiArrivalCode::needs($record))
                    ->mountUsing(function (Visit $record): void {
                        $this->requestArrivalCodes(collect([$record]));
                    })
                    ->schema(fn (Visit $record): array => $this->arrivalSchema($record, collect([$record])))
                    ->modalHeading(fn (Visit $record): string => 'Pasirašyti: '.(EspbiDocuments::LABELS[(string) $record->getAttribute('document')] ?? ''))
                    ->modalDescription(function (Visit $record): ?string {
                        if (EspbiArrivalCode::needs($record)) {
                            return 'Pirmiausia nusiunčiamas paruoštas atvykimas. Gydytojo kodas galioja šioje sesijoje iki 20:00 arba kitos dienos 8:00.';
                        }

                        if (! in_array((string) $record->getAttribute('document'), EspbiDocuments::PACKAGE, true)) {
                            return null;
                        }

                        return 'Aprašymas ir diagnozė e.sveikatoje pasirašomi kartu.';
                    })
                    ->modalSubmitActionLabel('Pasirašyti')
                    ->modalSubmitAction(fn ($action) => $action
                        ->icon('heroicon-o-pencil-square')
                        ->extraAttributes(['class' => 'unsigned-sign'], merge: true))
                    ->action(function (Visit $record, array $data): void {
                        $personalCode = $this->personalCodeFor($record, $data);
                        $this->keepPersonalCode($record, $personalCode);

                        try {
                            EspbiArrivalCode::confirm(collect([$record]), $data);
                            $url = app(SignVisitDocuments::class)->begin($record, [(string) $record->getAttribute('document')], [], $personalCode);
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title($exception->getMessage())
                                ->danger()
                                ->send();

                            return;
                        }

                        $this->forgetPersonalCode($record);

                        $this->redirect($url, navigate: false);
                    }),
                $edit = SignUnsignedDocument::make('edit')
                    ->label('Redaguoti')
                    ->icon('heroicon-o-pencil')
                    ->tooltip('Redaguoti')
                    ->color('gray')
                    ->modalHeading(fn (Visit $record): string => 'Redaguoti: '.(UnsignedDocumentQuery::labels()[(string) $record->getAttribute('document')] ?? ''))
                    ->modalDescription(function (Visit $record): ?string {
                        $name = $record->customer?->displayName() ?: '';
                        $when = $record->visit_starts?->timezone((string) config('app.timezone'))->format('Y-m-d H:i');

                        $text = trim($name.($when !== null && $when !== '' ? ' · '.$when : ''));

                        return $text === '' ? null : $text;
                    })
                    ->modalSubmitActionLabel('Išsaugoti')
                    ->modalCancelActionLabel('Grįžti')
                    ->modalWidth(Width::SixExtraLarge)
                    ->fillForm(fn (Visit $record): array => $this->documentState($record))
                    ->schema(fn (Visit $record): array => [
                        Grid::make(2)->schema($this->documentFields((string) $record->getAttribute('document'))),
                    ])
                    ->action(function (Visit $record, array $data): void {
                        $document = (string) $record->getAttribute('document');
                        $visit = Visit::query()->find($record->getKey());

                        if (! $visit instanceof Visit || ! array_key_exists($document, UnsignedDocumentQuery::labels())) {
                            return;
                        }

                        $templates = TemplateSave::pull($data);

                        if ($document === 'arrival') {
                            app(PrepareVisitArrival::class)->prepare($visit, $data);
                        } else {
                            $visit->update(Arr::only($data, EspbiDocuments::columns($document)));
                        }

                        TemplateSave::announce($templates);

                        Notification::make()
                            ->title('Dokumentas išsaugotas')
                            ->success()
                            ->send();
                    }),
                $cancel = SignUnsignedDocument::make('cancel')
                    ->label('Atšaukti')
                    ->icon('heroicon-o-x-mark')
                    ->tooltip('Atšaukti')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Visit $record): string => 'Atšaukti: '.(UnsignedDocumentQuery::labels()[(string) $record->getAttribute('document')] ?? ''))
                    ->modalDescription(function (Visit $record): string {
                        if ((string) $record->getAttribute('document') === 'arrival') {
                            return 'Atvykimo ruošinys iš vizito ištrinamas ir į ESPBI nesiunčiamas.';
                        }

                        $package = in_array((string) $record->getAttribute('document'), EspbiDocuments::PACKAGE, true)
                            ? ' Aprašymas ir diagnozė atšaukiami kartu.'
                            : '';

                        return 'Dokumento tekstas iš vizito ištrinamas ir į ESPBI nesiunčiamas.'.$package;
                    })
                    ->modalSubmitActionLabel('Atšaukti')
                    ->modalSubmitAction(fn ($action) => $action->icon('heroicon-o-x-mark'))
                    ->modalCancelActionLabel('Grįžti')
                    ->action(function (Visit $record): void {
                        $this->discardDocuments(collect([$record]));

                        Notification::make()
                            ->title('Dokumentas atšauktas')
                            ->success()
                            ->send();
                    }),
            ])
            ->recordUrl(null)
            ->tap(function () use ($edit, $send, $sign, $cancel): void {
                $edit->iconButton();
                $send->iconButton();
                $sign->iconButton();
                $cancel->iconButton();
            })
            ->toolbarActions([
                BulkAction::make('signSelected')
                    ->label('Pasirašyti')
                    ->icon('heroicon-o-pencil-square')
                    ->extraAttributes(['class' => 'unsigned-sign'], merge: true)
                    ->modal(function (): bool {
                        $records = $this->getSelectedTableRecords();

                        if ($records->pluck('customer_id')->unique()->count() !== 1) {
                            return false;
                        }

                        $record = $records->first();

                        return $record instanceof Visit && (
                            ! $this->hasPersonalCode($record)
                            || EspbiArrivalCode::doctors($this->arrivalVisits($records))->isNotEmpty()
                        );
                    })
                    ->mountUsing(function (): void {
                        $this->requestArrivalCodes($this->arrivalVisits($this->getSelectedTableRecords()));
                    })
                    ->schema(function (): array {
                        $records = $this->getSelectedTableRecords();
                        $record = $records->first();

                        return $record instanceof Visit
                            ? $this->arrivalSchema($record, $this->arrivalVisits($records))
                            : [];
                    })
                    ->modalHeading('Pasirašyti pažymėtus dokumentus')
                    ->modalDescription('Paruoštas atvykimas nusiunčiamas pirmiausia. Aprašymas ir diagnozė e.sveikatoje pasirašomi kartu. Keli to paties paciento vizitai pasirašomi paeiliui.')
                    ->modalSubmitActionLabel('Pasirašyti')
                    ->modalSubmitAction(fn ($action) => $action
                        ->icon('heroicon-o-pencil-square')
                        ->extraAttributes(['class' => 'unsigned-sign'], merge: true))
                    ->action(function (Collection $records, array $data): void {
                        if ($records->isEmpty()) {
                            return;
                        }

                        if ($records->pluck('customer_id')->unique()->count() > 1) {
                            Notification::make()
                                ->title('Vienu kartu galima pasirašyti tik vieno paciento dokumentus.')
                                ->danger()
                                ->send();

                            return;
                        }

                        $personalCode = $this->personalCodeFor($records->first(), $data);
                        $this->keepPersonalCode($records->first(), $personalCode);
                        $arrivals = $records->filter(
                            fn (Visit $record): bool => (string) $record->getAttribute('document') === 'arrival',
                        );
                        $documents = $records->filter(
                            fn (Visit $record): bool => (string) $record->getAttribute('document') !== 'arrival',
                        );

                        try {
                            EspbiArrivalCode::confirm($this->arrivalVisits($records), $data);

                            foreach ($arrivals as $arrival) {
                                $visit = Visit::query()->find($arrival->getKey());

                                if ($visit instanceof Visit && $visit->espbi_arrived_at === null) {
                                    app(CreateVisitArrival::class)->create($visit, CreateVisitArrival::choices($visit), $personalCode);
                                }
                            }

                            if ($documents->isEmpty()) {
                                $this->forgetPersonalCode($records->first());

                                Notification::make()
                                    ->title('Atvykimas nusiųstas.')
                                    ->success()
                                    ->send();

                                return;
                            }

                            $groups = $documents->groupBy(fn (Visit $record): int => (int) $record->getKey());
                            $pending = [];

                            foreach ($groups->slice(1) as $visitId => $rows) {
                                $pending[] = [
                                    'visit_id' => (int) $visitId,
                                    'documents' => $this->documentKeys($rows),
                                ];
                            }

                            $url = app(SignVisitDocuments::class)->begin(
                                $groups->first()->first(),
                                $this->documentKeys($groups->first()),
                                $pending,
                                $personalCode,
                            );
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title($exception->getMessage())
                                ->danger()
                                ->send();

                            return;
                        }

                        $this->forgetPersonalCode($records->first());

                        $this->redirect($url, navigate: false);
                    }),
                BulkAction::make('cancelSelected')
                    ->label('Atšaukti')
                    ->icon('heroicon-o-x-mark')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalHeading('Atšaukti pažymėtus dokumentus')
                    ->modalDescription('Pažymėtų dokumentų tekstas ištrinamas. Aprašymas ir diagnozė atšaukiami kartu. Į ESPBI niekas nesiunčiama.')
                    ->modalSubmitActionLabel('Atšaukti')
                    ->modalSubmitAction(fn ($action) => $action->icon('heroicon-o-x-mark'))
                    ->modalCancelActionLabel('Grįžti')
                    ->action(function (Collection $records): void {
                        if ($records->isEmpty()) {
                            return;
                        }

                        $this->discardDocuments($records);

                        Notification::make()
                            ->title('Dokumentai atšaukti')
                            ->success()
                            ->send();
                    }),
            ])
            ->defaultSort('visit_starts', 'desc')
            ->emptyStateHeading('Nepasirašytų dokumentų nėra')
            ->paginated([25, 50, 100]);
    }

    public function getTableRecordKey(Model|array $record): string
    {
        if (is_array($record)) {
            return $record[ArrayRecord::getKeyName()] ?? throw new LogicException('Record arrays must have a unique [key] entry for identification.');
        }

        return $record->getKey().'-'.(string) $record->getAttribute('document');
    }

    protected function resolveTableRecord(?string $key): Model|array|null
    {
        if (! is_string($key) || preg_match('/^(\d+)-([a-z0-9]+)$/', $key, $match) !== 1) {
            return null;
        }

        if (! array_key_exists($match[2], UnsignedDocumentQuery::labels())) {
            return null;
        }

        return UnsignedDocumentQuery::documents()
            ->where('visits.id', $match[1])
            ->where('visits.document', $match[2])
            ->first();
    }

    public function getAllSelectableTableRecordKeys(): array
    {
        $query = $this->getFilteredTableQuery() ?? $this->getTable()->getQuery();

        return $query->get()
            ->map(fn (Visit $record): string => $this->getTableRecordKey($record))
            ->values()
            ->all();
    }

    public function getSelectedTableRecordsQuery(bool $shouldFetchSelectedRecords = true, ?int $chunkSize = null): Builder
    {
        $query = $this->getTable()->getQuery();
        $keys = $this->isTrackingDeselectedTableRecords
            ? $this->deselectedTableRecords
            : $this->selectedTableRecords;

        $this->constrainDocumentKeys($query, $keys, $this->isTrackingDeselectedTableRecords);

        $query = $this->applySortingToTableQuery($query);

        if ($this->getTable()->shouldDeselectAllRecordsWhenFiltered()) {
            $query = $this->filterTableQuery($query);
        }

        return $query;
    }

    /**
     * @param  Collection<int, Visit>  $records
     */
    private function discardDocuments(Collection $records): void
    {
        $records
            ->groupBy(fn (Visit $record): int => (int) $record->getKey())
            ->each(function (Collection $rows): void {
                $visit = Visit::query()->find($rows->first()->getKey());

                if (! $visit instanceof Visit) {
                    return;
                }

                $keys = $rows->map(fn (Visit $record): string => (string) $record->getAttribute('document'))->all();

                if (in_array('arrival', $keys, true)) {
                    app(PrepareVisitArrival::class)->discard($visit);
                }

                EspbiDocuments::discard($visit, $this->documentKeys($rows));
            });
    }

    /**
     * @return array<int, mixed>
     */
    private function documentFields(string $document): array
    {
        return match ($document) {
            'arrival' => EspbiArrival::draftFields(),
            'e025' => EspbiE025::fields(),
            'diagnosis' => EspbiDiagnosis::fields(),
            'referral' => EspbiReferral::fields(),
            'prescription' => EspbiPrescription::fields(),
            default => [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function documentState(Visit $record): array
    {
        $document = (string) $record->getAttribute('document');
        $visit = Visit::query()->find($record->getKey()) ?? $record;
        $state = [];

        if ($document === 'arrival') {
            return PrepareVisitArrival::formState($visit);
        }

        foreach (EspbiDocuments::columns($document) as $column) {
            $value = $visit->getAttribute($column);
            $state[$column] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
        }

        if ($document === 'diagnosis' && blank($state['diagnosis_date'] ?? null)) {
            $state['diagnosis_date'] = now()->toDateString();
        }

        return $state;
    }

    /**
     * @param  Collection<int, Visit>  $visits
     * @return list<\Filament\Forms\Components\Component|\Filament\Schemas\Components\Component>
     */
    private function arrivalSchema(Visit $record, Collection $visits): array
    {
        $fields = [];

        if (! $this->hasPersonalCode($record)) {
            $fields[] = EspbiPersonalCode::field('espbi_personal_code_sign')->dehydrated();
        }

        foreach (EspbiArrivalCode::doctors($visits) as $doctor) {
            $fields[] = EspbiArrivalCode::field($doctor);
        }

        return $fields;
    }

    /**
     * @param  Collection<int, Visit>  $records
     * @return Collection<int, Visit>
     */
    private function arrivalVisits(Collection $records): Collection
    {
        return $records
            ->map(fn (Visit $record): ?Visit => Visit::query()->with('doctor')->find($record->getKey()))
            ->filter(fn (?Visit $visit): bool => $visit instanceof Visit)
            ->unique('id')
            ->values();
    }

    /**
     * @param  Collection<int, Visit>  $visits
     */
    private function requestArrivalCodes(Collection $visits): void
    {
        try {
            EspbiArrivalCode::request($visits);
        } catch (Throwable $exception) {
            Notification::make()
                ->title($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    private function hasPersonalCode(Visit $record): bool
    {
        $row = $this->personalCodes[(string) $record->customer_id] ?? null;

        return is_string($row) && preg_match('/^\d{11}$/', $row) === 1;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function personalCodeFor(Visit $record, array $data): string
    {
        $row = $this->personalCodes[(string) $record->customer_id] ?? null;

        if (is_string($row) && preg_match('/^\d{11}$/', $row) === 1) {
            return $row;
        }

        return EspbiPersonalCode::normalize($data['espbi_personal_code_sign'] ?? null);
    }

    private function keepPersonalCode(Visit $record, string $personalCode): void
    {
        if ($personalCode === '') {
            return;
        }

        $customerId = (string) $record->customer_id;
        $this->personalCodes[$customerId] = $personalCode;
    }

    private function forgetPersonalCode(Visit $record): void
    {
        $customerId = (string) $record->customer_id;
        unset($this->personalCodes[$customerId]);
        EspbiPersonalCode::forgetCustomer($customerId);
    }

    /**
     * @return array<int, Filter|SelectFilter>
     */
    private function filters(): array
    {
        return [
            Filter::make('customer_id')
                ->label('Pacientas')
                ->schema([
                    Select::make('value')
                        ->label('Pacientas')
                        ->placeholder('Visi')
                        ->searchable()
                        ->getSearchResultsUsing(function (string $search): array {
                            $like = '%'.$search.'%';

                            return Customer::query()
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
                    fn (Builder $query): Builder => $query->where('visits.customer_id', $data['value']),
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
                        ->options(fn (Get $get): array => User::query()
                            ->whereJsonContains('roles', UserRole::Doctor->value)
                            ->forDoctorList((bool) $get('show_archived'))
                            ->ordered()
                            ->get()
                            ->mapWithKeys(fn (User $user): array => [$user->id => $user->listedName() ?: '—'])
                            ->all())
                        ->key(fn (Get $get): string => $get('show_archived') ? 'unsigned-doctors-archived' : 'unsigned-doctors')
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

                            $selected = collect($this->selectedIds($get('value')));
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
                    $ids = $this->selectedIds($data['value'] ?? null);

                    return $query->when(
                        $ids !== [],
                        fn (Builder $query): Builder => $query->whereIn('visits.doctor_id', $ids),
                    );
                })
                ->indicateUsing(function (array $data): array {
                    $ids = $this->selectedIds($data['value'] ?? null);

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

            SelectFilter::make('document')
                ->label('Dokumentas')
                ->options(UnsignedDocumentQuery::labels())
                ->multiple()
                ->native(false)
                ->query(function (Builder $query, array $data): Builder {
                    $types = array_values(array_filter(
                        Arr::wrap($data['values'] ?? []),
                        fn (mixed $type): bool => is_string($type) && array_key_exists($type, UnsignedDocumentQuery::labels()),
                    ));

                    return $query->when(
                        $types !== [],
                        fn (Builder $query): Builder => $query->whereIn('visits.document', $types),
                    );
                }),
        ];
    }

    /**
     * @return list<int|string>
     */
    private function selectedIds(mixed $value): array
    {
        return collect(Arr::wrap($value))
            ->filter(fn (mixed $id): bool => filled($id))
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Visit>  $records
     * @return list<string>
     */
    private function documentKeys(Collection $records): array
    {
        $selected = $records
            ->map(fn (Visit $record): string => (string) $record->getAttribute('document'))
            ->all();

        return array_values(array_filter(
            array_keys(EspbiDocuments::LABELS),
            fn (string $document): bool => in_array($document, $selected, true),
        ));
    }

    /**
     * @param  Builder<Visit>  $query
     * @param  array<int, mixed>  $keys
     */
    private function constrainDocumentKeys(Builder $query, array $keys, bool $exclude): void
    {
        $pairs = [];

        foreach ($keys as $key) {
            if (! is_string($key) || preg_match('/^(\d+)-([a-z0-9]+)$/', $key, $match) !== 1) {
                continue;
            }

            if (! array_key_exists($match[2], UnsignedDocumentQuery::labels())) {
                continue;
            }

            $pairs[] = [$match[1], $match[2]];
        }

        if ($pairs === []) {
            if (! $exclude) {
                $query->whereRaw('0 = 1');
            }

            return;
        }

        $match = function (Builder $query) use ($pairs): void {
            foreach ($pairs as [$id, $document]) {
                $query->orWhere(function (Builder $query) use ($id, $document): void {
                    $query->where('visits.id', $id)->where('visits.document', $document);
                });
            }
        };

        if ($exclude) {
            $query->whereNot($match);

            return;
        }

        $query->where($match);
    }
}
