<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Concerns\AuthorizesArea;
use App\Models\User;
use App\Models\VisitType;
use App\Services\VisitStatistics as VisitStatisticsChart;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use UnitEnum;

class VisitStatistics extends Page
{
    use AuthorizesArea;

    protected static function accessArea(): string
    {
        return 'clinic';
    }

    protected static ?string $slug = 'visit-statistics';

    protected static ?string $title = 'Vizitų statistika';

    protected static ?string $navigationLabel = 'Vizitų statistika';

    protected static string|UnitEnum|null $navigationGroup = 'Vizitai';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?int $navigationSort = 3;

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    /**
     * @var array<string, mixed>|null
     */
    public ?array $report = null;

    public ?string $emptyMessage = null;

    public int $chartKey = 0;

    public function mount(): void
    {
        $this->form->fill([
            'date_from' => now()->startOfMonth()->toDateString(),
            'date_until' => now()->toDateString(),
            'visit_type_ids' => [],
            'show_non_functional' => false,
            'doctor_ids' => [],
            'show_archived_doctors' => false,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        DatePicker::make('date_from')
                            ->label('Data nuo')
                            ->native(false)
                            ->required()
                            ->displayFormat('Y-m-d'),

                        DatePicker::make('date_until')
                            ->label('Data iki')
                            ->native(false)
                            ->required()
                            ->displayFormat('Y-m-d')
                            ->afterOrEqual('date_from'),

                        Grid::make(1)
                            ->schema([
                                Select::make('visit_type_ids')
                                    ->label('Vizito tipas')
                                    ->multiple()
                                    ->native()
                                    ->key(fn (Get $get): string => $get('show_non_functional') ? 'statistics-types-all' : 'statistics-types')
                                    ->options(fn (Get $get): array => $this->typeOptions((bool) $get('show_non_functional')))
                                    ->extraInputAttributes(['size' => 8]),

                                Checkbox::make('show_non_functional')
                                    ->label('Rodyti nefunkcinius vizitus')
                                    ->default(false)
                                    ->live()
                                    ->afterStateUpdated(function (mixed $state): void {
                                        if (! $state) {
                                            $this->forgetNonFunctionalTypes();
                                        }
                                    }),
                            ]),

                        Grid::make(1)
                            ->schema([
                                Select::make('doctor_ids')
                                    ->label('Gydytojas')
                                    ->multiple()
                                    ->placeholder('Visi')
                                    ->key(fn (Get $get): string => $get('show_archived_doctors') ? 'statistics-doctors-archived' : 'statistics-doctors')
                                    ->options(fn (Get $get): array => $this->doctorOptions((bool) $get('show_archived_doctors')))
                                    ->searchable()
                                    ->preload()
                                    ->native(false),

                                Checkbox::make('show_archived_doctors')
                                    ->label('Rodyti archyvuotus')
                                    ->default(false)
                                    ->live()
                                    ->afterStateUpdated(function (mixed $state): void {
                                        if (! $state) {
                                            $this->forgetArchivedDoctors();
                                        }
                                    }),
                            ]),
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
                    ->id('visit-statistics-form')
                    ->livewireSubmitHandler('generate')
                    ->footer([
                        Actions::make([
                            Action::make('generate')
                                ->label('Rodyti')
                                ->submit('generate'),
                        ]),
                    ]),

                View::make('filament.pages.visit-statistics-chart'),
            ]);
    }

    public function generate(VisitStatisticsChart $statistics): void
    {
        $report = $statistics->dashboard($this->form->getState());

        $this->report = $report;
        $this->emptyMessage = $report === null ? 'Duomenų nerasta!' : null;
        $this->chartKey++;
    }

    public function updatedDataShowArchivedDoctors(mixed $state): void
    {
        if (! $state) {
            $this->forgetArchivedDoctors();
        }
    }

    public function updatedDataShowNonFunctional(mixed $state): void
    {
        if (! $state) {
            $this->forgetNonFunctionalTypes();
        }
    }

    private function forgetArchivedDoctors(): void
    {
        $selected = collect($this->data['doctor_ids'] ?? [])->filter(fn (mixed $id): bool => filled($id));

        if ($selected->isEmpty()) {
            return;
        }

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
            $this->data['doctor_ids'] = $remaining;
        }
    }

    private function forgetNonFunctionalTypes(): void
    {
        $selected = collect($this->data['visit_type_ids'] ?? [])->filter(fn (mixed $id): bool => filled($id));

        if ($selected->isEmpty()) {
            return;
        }

        $hidden = VisitType::query()
            ->whereKey($selected->all())
            ->where('non_functional', true)
            ->pluck('id')
            ->map(fn (mixed $id): string => (string) $id);
        $remaining = $selected
            ->reject(fn (mixed $id): bool => $hidden->contains((string) $id))
            ->values()
            ->all();

        if (count($remaining) !== $selected->count()) {
            $this->data['visit_type_ids'] = $remaining;
        }
    }

    /**
     * @return array<int|string, string>
     */
    private function typeOptions(bool $showNonFunctional): array
    {
        return VisitType::query()
            ->when(! $showNonFunctional, fn ($query) => $query->where('non_functional', false))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<int|string, string>
     */
    private function doctorOptions(bool $showArchived): array
    {
        return User::query()
            ->whereJsonContains('roles', UserRole::Doctor->value)
            ->forDoctorList($showArchived)
            ->ordered()
            ->get()
            ->mapWithKeys(fn (User $user): array => [$user->id => $user->listedName() ?: '—'])
            ->all();
    }
}
