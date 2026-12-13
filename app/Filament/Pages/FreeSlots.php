<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Pages\Concerns\ManagesVisits;
use App\Models\User;
use App\Models\VisitType;
use App\Services\FreeSlots as FreeSlotSearch;
use App\Support\PanelAccess;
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
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;

class FreeSlots extends Page
{
    use AuthorizesArea;
    use ManagesVisits;

    protected static function accessArea(): string
    {
        return 'calendar';
    }

    protected static ?string $slug = 'free-slots';

    protected static ?string $title = 'Laisvi laikai';

    protected static ?string $navigationLabel = 'Laisvi laikai';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?int $navigationSort = 0;

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    /**
     * @var list<array{starts: string, ends: string, date: string, weekday: string, time: string, label: string}>
     */
    public array $openings = [];

    public ?int $doctorId = null;

    public ?int $visitTypeId = null;

    public ?string $emptyMessage = null;

    public function mount(): void
    {
        $this->form->fill([
            'doctor_id' => PanelAccess::forcedDoctorId(),
            'visit_type_id' => null,
            'minutes' => 30,
            'date_from' => now()->toDateString(),
            'show_archived_doctors' => false,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        Grid::make(1)
                            ->visible(fn (): bool => PanelAccess::forcedDoctorId() === null)
                            ->schema([
                                Select::make('doctor_id')
                                    ->label('Gydytojas')
                                    ->required()
                                    ->searchable()
                                    ->preload()
                                    ->native(false)
                                    ->key(fn (Get $get): string => $get('show_archived_doctors') ? 'free-slots-doctors-archived' : 'free-slots-doctors')
                                    ->options(fn (Get $get): array => $this->doctorOptions((bool) $get('show_archived_doctors'))),

                                Checkbox::make('show_archived_doctors')
                                    ->label('Rodyti archyvuotus')
                                    ->default(false)
                                    ->live()
                                    ->afterStateUpdated(function (mixed $state): void {
                                        if (! $state) {
                                            $this->forgetArchivedDoctor();
                                        }
                                    }),
                            ]),

                        Select::make('visit_type_id')
                            ->label('Vizito tipas')
                            ->placeholder('Visi')
                            ->searchable()
                            ->preload()
                            ->native(false)
                            ->options(fn (): array => VisitType::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->live()
                            ->afterStateUpdated(function (mixed $state, Set $set): void {
                                if (blank($state)) {
                                    return;
                                }

                                $minutes = VisitType::query()->whereKey($state)->value('default_time');

                                if ($minutes) {
                                    $set('minutes', (int) $minutes);
                                }
                            }),

                        Select::make('minutes')
                            ->label('Trukmė')
                            ->required()
                            ->native(false)
                            ->live()
                            ->options(fn (Get $get): array => $this->durationOptions(
                                filled($get('visit_type_id'))
                                    ? (int) VisitType::query()->whereKey($get('visit_type_id'))->value('default_time')
                                    : null,
                            )),

                        DatePicker::make('date_from')
                            ->label('Ieškoti nuo')
                            ->native(false)
                            ->required()
                            ->displayFormat('Y-m-d')
                            ->minDate(now()->toDateString()),

                        Actions::make([
                            Action::make('search')
                                ->label('Ieškoti')
                                ->submit('search'),
                        ]),

                        View::make('filament.pages.free-slots')
                            ->columnSpanFull()
                            ->visible(fn (): bool => $this->openings !== [] || filled($this->emptyMessage)),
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
                    ->id('free-slots-form')
                    ->livewireSubmitHandler('search'),
            ]);
    }

    public function search(FreeSlotSearch $slots): void
    {
        $state = $this->form->getState();
        $doctorId = (int) (PanelAccess::forcedDoctorId() ?? $state['doctor_id']);
        $found = $slots->search($doctorId, (int) $state['minutes'], Carbon::parse((string) $state['date_from']));

        $this->doctorId = $doctorId;
        $this->visitTypeId = filled($state['visit_type_id'] ?? null) ? (int) $state['visit_type_id'] : null;
        $this->openings = $found;
        $this->emptyMessage = $found === [] ? 'Per artimiausias '.FreeSlotSearch::HORIZON_DAYS.' dienas laisvų laikų nerasta.' : null;
    }

    protected function defaultVisitDoctorId(): ?int
    {
        return PanelAccess::forcedDoctorId() ?? $this->doctorId;
    }

    protected function defaultVisitTypeId(): ?int
    {
        return $this->visitTypeId;
    }

    protected function afterVisitSaved(): void
    {
        $this->search(app(FreeSlotSearch::class));
    }

    private function forgetArchivedDoctor(): void
    {
        $selected = $this->data['doctor_id'] ?? null;

        if (! filled($selected)) {
            return;
        }

        $archived = User::query()
            ->whereKey($selected)
            ->where('status', UserStatus::Archived->value)
            ->exists();

        if ($archived) {
            $this->data['doctor_id'] = null;
        }
    }

    /**
     * @return array<int, string>
     */
    private function durationOptions(?int $extra = null): array
    {
        $options = [
            15 => '15 min.',
            30 => '30 min.',
            45 => '45 min.',
            60 => '60 min.',
            90 => '90 min.',
            120 => '120 min.',
        ];

        for ($minutes = 150; $minutes <= 8 * 60; $minutes += 30) {
            $options[$minutes] = $this->hourLabel($minutes);
        }

        if ($extra && $extra > 0 && ! isset($options[$extra])) {
            $options[$extra] = $extra >= 150 && $extra % 30 === 0
                ? $this->hourLabel($extra)
                : $extra.' min.';
            ksort($options);
        }

        return $options;
    }

    private function hourLabel(int $minutes): string
    {
        $hours = $minutes / 60;

        return floor($hours) === $hours
            ? ((int) $hours).' val.'
            : str_replace('.', ',', (string) $hours).' val.';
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
