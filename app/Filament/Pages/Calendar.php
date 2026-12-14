<?php

namespace App\Filament\Pages;

use App\Enums\CustomerInformed;
use App\Enums\ScheduleType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Forms\InlineCustomer;
use App\Filament\Pages\Concerns\ManagesDayNotes;
use App\Filament\Pages\Concerns\ManagesVisits;
use App\Models\Customer;
use App\Models\Note;
use App\Models\User;
use App\Models\Visit;
use App\Models\WorkSchedule;
use App\Support\PanelAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Livewire\Attributes\Renderless;

class Calendar extends Page
{
    use AuthorizesArea;
    use ManagesDayNotes;
    use ManagesVisits;

    protected static function accessArea(): string
    {
        return 'calendar';
    }

    protected static ?string $slug = 'calendar';

    protected static ?string $title = 'Kalendorius';

    protected static ?string $navigationLabel = 'Kalendorius';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?int $navigationSort = -2;

    protected string $view = 'filament.pages.calendar';

    /**
     * @var array{doctor_id: array<int|string>, cabinet_id: array<int|string>, customer_id: int|string|null, show_archived_doctors: bool}
     */
    public array $filters = [
        'doctor_id' => [],
        'cabinet_id' => [],
        'customer_id' => null,
        'show_archived_doctors' => false,
    ];

    public ?string $noteDate = null;

    public function mount(): void
    {
        if ($cabinet = PanelAccess::defaultCabinetId()) {
            $this->filters['cabinet_id'] = [$cabinet];
        }

        $this->filtersForm->fill($this->filters);
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->statePath('filters')
            ->live()
            ->components([
                Grid::make(1)
                    ->visible(fn (): bool => PanelAccess::forcedDoctorId() === null)
                    ->schema([
                        Select::make('doctor_id')
                            ->label('Gydytojas')
                            ->key(fn (Get $get): string => $get('show_archived_doctors') ? 'calendar-doctors-archived' : 'calendar-doctors')
                            ->multiple()
                            ->options(fn (): array => $this->userOptions(UserRole::Doctor))
                            ->searchable()
                            ->placeholder('Visi')
                            ->native(false),

                        Checkbox::make('show_archived_doctors')
                            ->label('Rodyti archyvuotus')
                            ->default(false)
                            ->live(),
                    ]),

                Select::make('cabinet_id')
                    ->label('Kabinetas')
                    ->multiple()
                    ->options(fn (): array => $this->userOptions(UserRole::Room))
                    ->searchable()
                    ->placeholder('Visi')
                    ->native(false),

                Select::make('customer_id')
                    ->label('Pacientas')
                    ->searchable()
                    ->searchPrompt(PanelAccess::seesPhones() ? 'Vardas, pavardė arba telefonas' : 'Vardas arba pavardė')
                    ->noSearchResultsMessage('Pacientų nerasta')
                    ->getSearchResultsUsing(fn (string $search): array => Customer::query()
                        ->matchingSearch($search, PanelAccess::seesPhones())
                        ->orderBy('surname')
                        ->orderBy('name')
                        ->limit(30)
                        ->get()
                        ->mapWithKeys(fn (Customer $customer): array => [$customer->id => InlineCustomer::optionLabel($customer)])
                        ->all())
                    ->getOptionLabelUsing(fn (mixed $value): ?string => ($customer = Customer::query()->find($value))
                        ? InlineCustomer::optionLabel($customer)
                        : null)
                    ->placeholder('Visi')
                    ->native(false),
            ]);
    }

    /**
     * @return list<array{date: string, label: string, upcoming: bool}>
     */
    public function patientVisits(): array
    {
        $customer = $this->filters['customer_id'] ?? null;

        if (blank($customer)) {
            return [];
        }

        $query = fn (): Builder => Visit::query()
            ->forCurrentUser()
            ->with('doctor')
            ->where('customer_id', $customer);
        $today = today();

        $past = $query()
            ->where('visit_starts', '<', $today)
            ->orderByDesc('visit_starts')
            ->limit(5)
            ->get()
            ->reverse();
        $upcoming = $query()
            ->where('visit_starts', '>=', $today)
            ->orderBy('visit_starts')
            ->limit(10)
            ->get();

        return $past->concat($upcoming)
            ->map(fn (Visit $visit): array => [
                'date' => $visit->visit_starts->toDateString(),
                'label' => $visit->visit_starts->format('Y-m-d H:i')
                    .(($doctor = $visit->doctor?->listedName()) ? ' · '.$doctor : ''),
                'upcoming' => $visit->visit_starts->greaterThanOrEqualTo($today),
            ])
            ->values()
            ->all();
    }

    public function updatedFilters(): void
    {
        if (! ($this->filters['show_archived_doctors'] ?? false)) {
            $this->forgetArchivedDoctorFilter();
        }

        $this->dispatch('calendar-refresh');
        $this->js('document.title = '.Js::from($this->browserTabTitle()));
    }

    private function browserTabTitle(): string
    {
        $ids = $this->selectedIds('doctor_id');
        $brand = filament()->getBrandName();

        if ($ids === []) {
            return 'Kalendorius - '.$brand;
        }

        $names = User::query()
            ->whereKey($ids)
            ->get()
            ->sortBy(function (User $user) use ($ids): int {
                $position = array_search($user->id, $ids, true);

                return $position === false ? PHP_INT_MAX : $position;
            })
            ->map(fn (User $user): ?string => $user->listedName())
            ->filter()
            ->implode(', ');

        if ($names === '') {
            return 'Kalendorius - '.$brand;
        }

        return $names.' - '.$brand;
    }

    /**
     * @return list<array<string, mixed>>
     */
    #[Renderless]
    public function events(string $start, string $end): array
    {
        $rangeStart = $this->calendarDate($start);
        $rangeEnd = $this->calendarDate($end);

        if (! $rangeStart || ! $rangeEnd) {
            return [];
        }

        $doctorIds = PanelAccess::forcedDoctorId() !== null
            ? [PanelAccess::forcedDoctorId()]
            : $this->selectedIds('doctor_id');
        $cabinetIds = $this->selectedIds('cabinet_id');

        $events = Visit::query()
            ->with(['customer', 'visitType', 'doctor', 'cabinet'])
            ->forCurrentUser()
            ->where('visit_starts', '<', $rangeEnd)
            ->where('visit_ends', '>', $rangeStart)
            ->when($doctorIds !== [], fn (Builder $query) => $query->whereIn('doctor_id', $doctorIds))
            ->when($cabinetIds !== [], fn (Builder $query) => $query->whereIn('cabinet_id', $cabinetIds))
            ->when(filled($this->filters['customer_id'] ?? null), fn (Builder $query) => $query->where('customer_id', $this->filters['customer_id']))
            ->orderBy('visit_starts')
            ->get()
            ->map(fn (Visit $visit): array => $this->eventPayload($visit))
            ->all();

        if (count($doctorIds) === 1) {
            array_push($events, ...$this->workScheduleEvents($doctorIds[0], $rangeStart, $rangeEnd));
        }

        return $events;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function workScheduleEvents(int $doctorId, Carbon $rangeStart, Carbon $rangeEnd): array
    {
        return WorkSchedule::query()
            ->where('user_id', $doctorId)
            ->where('type', ScheduleType::Work)
            ->where('starts_at', '<', $rangeEnd)
            ->where('ends_at', '>', $rangeStart)
            ->orderBy('starts_at')
            ->get()
            ->map(fn (WorkSchedule $schedule): array => [
                'id' => 'schedule-'.$schedule->id,
                'start' => $schedule->starts_at->format('Y-m-d\TH:i:s'),
                'end' => $schedule->ends_at->format('Y-m-d\TH:i:s'),
                'display' => 'background',
                'editable' => false,
                'interactive' => false,
                'backgroundColor' => '#3dcc4a',
                'classNames' => ['fc-work-schedule'],
                'extendedProps' => [
                    'schedule' => true,
                ],
            ])
            ->all();
    }

    #[Renderless]
    public function moveVisit(int|string $visit, string $start, string $end): bool
    {
        $record = Visit::query()->forCurrentUser()->find($visit);
        $starts = $this->calendarDate($start);
        $ends = $this->calendarDate($end);

        if (! $record || ! $starts || ! $ends || $ends->lessThanOrEqualTo($starts)) {
            return false;
        }

        if ($record->visit_starts && $record->visit_ends && $record->visit_starts->diffInMinutes($record->visit_ends) > 12 * 60) {
            return false;
        }

        $record->update([
            'visit_starts' => $starts,
            'visit_ends' => $ends,
        ]);

        return true;
    }

    #[Renderless]
    public function toggleInformed(int|string $visit): ?string
    {
        $record = Visit::query()->forCurrentUser()->find($visit);

        if (! $record) {
            return null;
        }

        $record->update([
            'customer_informed' => $record->customer_informed ? null : CustomerInformed::Confirmed,
        ]);

        return $record->customer_informed?->value;
    }

    #[Renderless]
    public function toggleArrived(int|string $visit): bool
    {
        $record = Visit::query()->forCurrentUser()->find($visit);

        if (! $record) {
            return false;
        }

        $next = ! $record->arrived;

        $record->update([
            'arrived' => $next,
            'accepted' => $next ? (bool) $record->accepted : false,
        ]);

        $this->dispatch('arrived-refresh');

        return (bool) $record->arrived;
    }

    /**
     * @param  list<mixed>  $dates
     * @return array<string, array{count: int, notes: list<array{author: ?string, message: string}>}>
     */
    #[Renderless]
    public function noteCounts(array $dates): array
    {
        $days = collect($dates)
            ->filter(fn (mixed $date): bool => is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1)
            ->unique()
            ->values();

        $notes = $days->isEmpty() ? collect() : Note::query()
            ->with('user')
            ->whereDate('date', '>=', $days->min())
            ->whereDate('date', '<=', $days->max())
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Note $note): string => $note->date->toDateString());

        return $days
            ->mapWithKeys(function (string $date) use ($notes): array {
                $dayNotes = $notes->get($date, collect());

                return [$date => [
                    'count' => $dayNotes->count(),
                    'notes' => $dayNotes
                        ->map(fn (Note $note): array => [
                            'author' => filled($note->name)
                                ? trim($note->name.' '.($note->surname ?? ''))
                                : $note->user?->listedName(),
                            'message' => Str::limit(trim((string) $note->message), 200),
                        ])
                        ->values()
                        ->all(),
                ]];
            })
            ->all();
    }

    public function openDayNotes(string $date): void
    {
        $this->noteDate = $date;
        $this->mountAction('dayNotes');
    }

    public function dayNotesAction(): Action
    {
        return Action::make('dayNotes')
            ->modalHeading('Prikabinti dienos pranešimai')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Atšaukti')
            ->modalContent(fn (): View => view('filament.pages.day-notes', [
                'notes' => Note::query()
                    ->with('user')
                    ->whereDate('date', $this->noteDate)
                    ->latest('id')
                    ->get(),
            ]));
    }

    protected function defaultVisitDoctorId(): ?int
    {
        if ($doctor = PanelAccess::forcedDoctorId()) {
            return $doctor;
        }

        $doctors = $this->selectedIds('doctor_id');

        return count($doctors) === 1 ? $doctors[0] : null;
    }

    protected function defaultVisitCabinetId(): ?int
    {
        $cabinets = $this->selectedIds('cabinet_id');

        return count($cabinets) === 1 ? $cabinets[0] : null;
    }

    private function forgetArchivedDoctorFilter(): void
    {
        $current = collect($this->filters['doctor_id'] ?? [])
            ->filter(fn (mixed $id): bool => filled($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->values();

        if ($current->isEmpty()) {
            return;
        }

        $archivedIds = User::query()
            ->whereKey($current->all())
            ->where('status', UserStatus::Archived->value)
            ->pluck('id')
            ->all();

        $next = $current
            ->reject(fn (int $id): bool => in_array($id, $archivedIds, true))
            ->values()
            ->all();

        if ($next === $current->all()) {
            return;
        }

        $this->filters['doctor_id'] = $next;
    }

    /**
     * @return array<int|string, string>
     */
    private function userOptions(UserRole $role): array
    {
        return User::query()
            ->whereJsonContains('roles', $role->value)
            ->exceptAdministrators()
            ->when(
                $role === UserRole::Doctor,
                fn (Builder $query): Builder => $query->forDoctorList((bool) ($this->filters['show_archived_doctors'] ?? false)),
            )
            ->ordered()
            ->get()
            ->mapWithKeys(fn (User $user): array => [$user->id => $user->listedName() ?: '—'])
            ->all();
    }

    /**
     * @return list<int>
     */
    private function selectedIds(string $key): array
    {
        return collect($this->filters[$key] ?? [])
            ->filter(fn (mixed $id): bool => filled($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function eventPayload(Visit $visit): array
    {
        $color = $this->eventColor($visit->visitType?->color);
        $starts = $visit->visit_starts;
        $ends = $visit->visit_ends;
        $storedEnd = null;

        if ($starts && $ends && $starts->diffInMinutes($ends) > 12 * 60) {
            $minutes = $visit->visitType?->default_time ?: 60;
            $storedEnd = $ends->format('Y-m-d H:i');
            $ends = $starts->copy()->addMinutes(max(15, $minutes));
        }

        return [
            'id' => (string) $visit->id,
            'title' => $visit->customer?->displayName() ?: '—',
            'start' => $starts?->format('Y-m-d\TH:i:s'),
            'end' => $ends?->format('Y-m-d\TH:i:s'),
            'backgroundColor' => $color,
            'borderColor' => $color,
            'textColor' => $this->textColor($color),
            'editable' => $storedEnd === null,
            'extendedProps' => [
                'phone' => PanelAccess::seesPhones() ? $visit->customer?->phone : null,
                'type' => $visit->visitType?->name,
                'doctor' => $visit->doctor?->listedName(),
                'cabinet' => $visit->cabinet?->listedName(),
                'informed' => $visit->customer_informed?->value,
                'arrived' => (bool) $visit->arrived,
                'accepted' => (bool) $visit->accepted,
                'storedEnd' => $storedEnd,
                'comment' => filled($visit->comment) ? Str::limit(trim($visit->comment), 300) : null,
            ],
        ];
    }

    private function eventColor(?string $color): string
    {
        return (is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1)
            ? $color
            : '#3a87ad';
    }

    private function textColor(string $hex): string
    {
        $red = hexdec(substr($hex, 1, 2));
        $green = hexdec(substr($hex, 3, 2));
        $blue = hexdec(substr($hex, 5, 2));
        $luminance = (0.299 * $red + 0.587 * $green + 0.114 * $blue) / 255;

        return $luminance > 0.62 ? '#222222' : '#ffffff';
    }
}
