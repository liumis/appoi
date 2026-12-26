<?php

namespace App\Filament\Pages\Concerns;

use App\Enums\CustomerInformed;
use App\Enums\UserRole;
use App\Filament\Forms\DentalCertificate;
use App\Filament\Forms\EspbiVisit;
use App\Filament\Forms\InlineCustomer;
use App\Filament\Forms\PatientReminder;
use App\Filament\Forms\TemplateSave;
use App\Filament\Forms\VisitServices;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitService;
use App\Models\VisitType;
use App\Services\Espbi\PrepareVisitArrival;
use App\Support\PanelAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

trait ManagesVisits
{
    public function openCreate(string $start, string $end, int|string|null $cabinet = null): void
    {
        $this->mountAction('createVisit', [
            'start' => $start,
            'end' => $end,
            'cabinet' => $cabinet,
        ]);
    }

    public function openVisit(int|string $visit): void
    {
        $this->mountAction('editVisit', [
            'visit' => $visit,
        ]);
    }

    public function createVisitAction(): Action
    {
        return Action::make('createVisit')
            ->modalHeading('Naujas vizitas')
            ->modalSubmitActionLabel('Išsaugoti')
            ->modalCancelAction(fn (Action $action): Action => $this->confirmVisitClose($action))
            ->modalWidth(Width::SixExtraLarge)
            ->model(Visit::class)
            ->successNotificationTitle('Vizitas sukurtas')
            ->fillForm(function (array $arguments): array {
                $customer = filled($arguments['customer'] ?? null)
                    ? Customer::query()->find($arguments['customer'])
                    : null;

                return [
                    'visit_starts' => $this->calendarDate($arguments['start'] ?? null)?->format('Y-m-d H:i:s'),
                    'visit_ends' => $this->calendarDate($arguments['end'] ?? null)?->format('Y-m-d H:i:s'),
                    'doctor_id' => filled($arguments['doctor'] ?? null)
                        ? (int) $arguments['doctor']
                        : ($customer?->reminder_doctor_id ?? $this->defaultVisitDoctorId()),
                    'cabinet_id' => filled($arguments['cabinet'] ?? null)
                        ? (int) $arguments['cabinet']
                        : $this->defaultVisitCabinetId(),
                    'customer_id' => $customer?->id,
                    'editing_customer' => $customer !== null,
                    'edit_customer' => [
                        'name' => $customer?->name,
                        'surname' => $customer?->surname,
                        'phone' => $customer?->phone,
                        'email' => $customer?->email,
                        'birthdate' => $customer?->birthdate?->toDateString(),
                        'accept_sms' => (bool) $customer?->accept_sms,
                        'comment' => $customer?->comment,
                    ],
                    'reminder_on' => $customer?->reminder_on?->toDateString(),
                    'reminder' => $customer?->reminder,
                    'reminder_doctor_id' => $customer?->reminder_doctor_id,
                    'arrived' => false,
                    ...($this->defaultVisitTypeId() ? ['visit_type_id' => $this->defaultVisitTypeId()] : []),
                ];
            })
            ->extraModalFooterActions([
                $this->arrivedFooterAction(),
            ])
            ->schema($this->visitSchema())
            ->action(function (array $data): void {
                if ($doctor = PanelAccess::forcedDoctorId()) {
                    $data['doctor_id'] = $doctor;
                }

                $data['author_id'] = auth()->id();
                $reminder = PatientReminder::pull($data);
                $services = VisitServices::pull($data);
                $templates = TemplateSave::pull($data);

                $visit = Visit::query()->create($data);
                PatientReminder::save($visit->customer_id, $reminder);
                VisitServices::save($visit, $services);
                TemplateSave::announce($templates);
                $this->afterVisitSaved();
            });
    }

    public function editVisitAction(): Action
    {
        return Action::make('editVisit')
            ->modalHeading(fn (Visit $record): string => $this->visitHeading($record))
            ->modalDescription(fn (Visit $record): string => $record->summary())
            ->modalSubmitActionLabel('Išsaugoti')
            ->modalCancelAction(false)
            ->modalWidth(Width::SixExtraLarge)
            ->model(Visit::class)
            ->record(fn (array $arguments): Visit => Visit::query()->forCurrentUser()->findOrFail($arguments['visit'] ?? 0))
            ->successNotificationTitle('Vizitas atnaujintas')
            ->fillForm(fn (Visit $record): array => $this->visitFormData($record))
            ->extraModalFooterActions([
                $this->arrivedFooterAction(),
                Action::make('refreshVisit')
                    ->label('Atnaujinti')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->databaseTransaction(false)
                    ->action(function (Visit $record): void {
                        $this->reloadVisitForm($record);
                    }),
                $this->deleteVisitFooterAction(),
            ])
            ->schema($this->visitSchema())
            ->action(function (array $data, Visit $record, Action $action): void {
                if ($doctor = PanelAccess::forcedDoctorId()) {
                    $data['doctor_id'] = $doctor;
                }

                $reminder = PatientReminder::pull($data);
                $services = VisitServices::pull($data);
                $templates = TemplateSave::pull($data);

                $record->update($data);
                PatientReminder::save($record->customer_id, $reminder);
                VisitServices::save($record, $services);
                TemplateSave::announce($templates);
                TemplateSave::clear($this);
                $this->ensureVisitArrival($record);
                $this->afterVisitSaved();

                Notification::make()
                    ->title('Vizitas atnaujintas')
                    ->success()
                    ->send();

                $action->halt();
            });
    }

    /**
     * @return array<string, mixed>
     */
    protected function visitFormData(Visit $record): array
    {
        $record->loadMissing(['customer', 'services']);

        return [
            'cabinet_id' => $record->cabinet_id,
            'doctor_id' => $record->doctor_id,
            'customer_id' => $record->customer_id,
            'visit_type_id' => $record->visit_type_id,
            'visit_starts' => $record->visit_starts?->format('Y-m-d H:i:s'),
            'visit_ends' => $record->visit_ends?->format('Y-m-d H:i:s'),
            'customer_informed' => $record->customer_informed?->value,
            'arrived' => (bool) $record->arrived,
            'is_first_visit' => (bool) $record->is_first_visit,
            'comment' => $record->comment,
            'services_comment' => $record->services_comment,
            'reminder_on' => $record->customer?->reminder_on?->toDateString(),
            'reminder' => $record->customer?->reminder,
            'reminder_doctor_id' => $record->customer?->reminder_doctor_id,
            'services' => $record->services->map(fn (VisitService $service): array => [
                'price_item_id' => $service->price_item_id,
                'price' => $service->price,
            ])->all(),
            'espbi_arrived_at' => $record->espbi_arrived_at?->format('Y-m-d H:i:s'),
            ...PrepareVisitArrival::formState($record),
            'e025_complaint' => $record->e025_complaint,
            'e025_anamnesis' => $record->e025_anamnesis,
            'e025_objective' => $record->e025_objective,
            'e025_plan' => $record->e025_plan,
            'e025_tests' => $record->e025_tests,
            'e025_treatment' => $record->e025_treatment,
            'e025_recommendations' => $record->e025_recommendations,
            'e025_remarks' => $record->e025_remarks,
            'diagnosis_code' => $record->diagnosis_code,
            'diagnosis_type' => $record->diagnosis_type,
            'diagnosis_status' => $record->diagnosis_status,
            'diagnosis_verification' => $record->diagnosis_verification,
            'diagnosis_severity' => $record->diagnosis_severity,
            'diagnosis_date' => $record->diagnosis_date?->format('Y-m-d') ?? now()->toDateString(),
            'diagnosis_notes' => $record->diagnosis_notes,
            'diagnosis_circumstances' => $record->diagnosis_circumstances,
            'diagnosis_complaint' => $record->diagnosis_complaint,
            'diagnosis_anamnesis' => $record->diagnosis_anamnesis,
            'diagnosis_objective' => $record->diagnosis_objective,
            'diagnosis_treatment' => $record->diagnosis_treatment,
            'diagnosis_recommendations' => $record->diagnosis_recommendations,
            'referral_type' => $record->referral_type,
            'referral_note' => $record->referral_note,
            'referral_complaint' => $record->referral_complaint,
            'referral_anamnesis' => $record->referral_anamnesis,
            'referral_objective' => $record->referral_objective,
            'referral_treatment' => $record->referral_treatment,
            'prescription_type' => $record->prescription_type,
            'prescription_product_id' => $record->prescription_product_id,
            'prescription_name' => $record->prescription_name,
            'prescription_substance' => $record->prescription_substance,
            'prescription_strength' => $record->prescription_strength,
            'prescription_form' => $record->prescription_form,
            'prescription_making' => $record->prescription_making,
            'prescription_dosage' => $record->prescription_dosage,
            ...DentalCertificate::formState($record),
        ];
    }

    protected function reloadVisitForm(Visit $record): void
    {
        $record->refresh();
        $record->unsetRelations();

        $schema = $this->getSchema('mountedActionSchema0');
        $current = $schema?->getRawState() ?? [];
        $state = [
            ...(is_array($current) ? $current : $current->toArray()),
            ...$this->visitFormData($record),
        ];

        foreach (['e025', 'diagnosis', 'referral', 'prescription', 'arrival'] as $key) {
            $state['save_'.$key.'_template'] = false;
            $state[$key.'_template_name'] = null;
        }

        $schema?->fill($state, shouldCallHydrationHooks: false, shouldFillStateWithNull: false);

        Notification::make()
            ->title('Duomenys perkrauti')
            ->body('Rodomi paskutiniai išsaugoti duomenys.')
            ->success()
            ->send();
    }

    protected function arrivedFooterAction(): Action
    {
        return Action::make('toggleArrived')
            ->label('Atvyko')
            ->icon(fn (): string => $this->visitArrived() ? 'heroicon-s-check-circle' : 'heroicon-o-check-circle')
            ->color(fn (): string => $this->visitArrived() ? 'success' : 'gray')
            ->action(function (): void {
                $schema = $this->getSchema('mountedActionSchema0');
                $current = $schema?->getRawState() ?? ($this->mountedActions[0]['data'] ?? []);
                $current = is_array($current) ? $current : $current->toArray();
                $next = ! (bool) ($current['arrived'] ?? false);
                $current['arrived'] = $next;

                if (isset($this->mountedActions[0])) {
                    $this->mountedActions[0]['data'] = $current;
                }

                $schema?->fill($current, shouldCallHydrationHooks: false, shouldFillStateWithNull: false);

                $record = $this->mountedActions[0]['arguments']['visit'] ?? null;
                $visit = $record ? Visit::query()->forCurrentUser()->find($record) : null;

                if ($visit) {
                    $visit->update(['arrived' => $next]);
                    $this->dispatch('calendar-refresh');
                }
            });
    }

    protected function deleteVisitFooterAction(): Action
    {
        return Action::make('deleteVisit')
            ->label('Atšaukti')
            ->icon('heroicon-o-trash')
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Ištrinti vizitą?')
            ->modalDescription(fn (Visit $record): string => $record->summary())
            ->modalSubmitActionLabel('Trinti')
            ->modalCancelActionLabel('Grįžti')
            ->cancelParentActions()
            ->action(function (Visit $record): void {
                $record->delete();
                $this->afterVisitSaved();

                Notification::make()
                    ->title('Vizitas ištrintas')
                    ->success()
                    ->send();
            });
    }

    protected function visitArrived(): bool
    {
        return (bool) ($this->mountedActions[0]['data']['arrived'] ?? false);
    }

    protected function ensureVisitArrival(Visit $record): void
    {
        $schema = $this->getSchema('mountedActionSchema0');
        $state = $schema?->getRawState() ?? ($this->mountedActions[0]['data'] ?? []);
        $state = is_array($state) ? $state : $state->toArray();
        $wasPrepared = $record->arrival_prepared_at !== null;

        app(PrepareVisitArrival::class)->storeChoices($record, $state);
        app(PrepareVisitArrival::class)->afterClinicalSave($record, $state);
        $record->refresh();

        if ($wasPrepared || $record->arrival_prepared_at === null) {
            return;
        }

        $state = [
            ...$state,
            ...PrepareVisitArrival::formState($record),
        ];

        if (isset($this->mountedActions[0])) {
            $this->mountedActions[0]['data'] = $state;
        }

        $schema?->fill($state, shouldCallHydrationHooks: false, shouldFillStateWithNull: false);
    }

    protected function defaultVisitDoctorId(): ?int
    {
        return null;
    }

    protected function defaultVisitCabinetId(): ?int
    {
        return null;
    }

    protected function defaultVisitTypeId(): ?int
    {
        return null;
    }

    protected function afterVisitSaved(): void
    {
        $this->dispatch('calendar-refresh');
    }

    /**
     * @return array<int, Tabs>
     */
    protected function visitSchema(): array
    {
        return [
            EspbiVisit::wrap([
                $this->userField('cabinet_id', 'cabinet', 'Kabinetas', UserRole::Room),
                $this->userField('doctor_id', 'doctor', 'Gydytojas', UserRole::Doctor),

                DateTimePicker::make('visit_starts')
                    ->label('Pradžia')
                    ->seconds(false)
                    ->native(false)
                    ->live()
                    ->required(),

                DateTimePicker::make('visit_ends')
                    ->label('Pabaiga')
                    ->seconds(false)
                    ->native(false)
                    ->required()
                    ->after('visit_starts'),

                ...InlineCustomer::fields(),

                Select::make('visit_type_id')
                    ->label('Vizito tipas')
                    ->relationship('visitType', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->native(false)
                    ->live()
                    ->afterStateUpdated(function (Get $get, Set $set, mixed $state): void {
                        if (blank($state) || blank($get('visit_starts'))) {
                            return;
                        }

                        $minutes = VisitType::query()->find($state)?->default_time;

                        if (! $minutes) {
                            return;
                        }

                        $set(
                            'visit_ends',
                            Carbon::parse($get('visit_starts'))->addMinutes($minutes)->format('Y-m-d H:i:s'),
                        );
                    }),

                Select::make('customer_informed')
                    ->label('Patvirtinimas')
                    ->options(CustomerInformed::class)
                    ->native(false),

                Toggle::make('arrived')
                    ->label('Atvyko')
                    ->default(false),

                Toggle::make('is_first_visit')
                    ->label('Pirminis vizitas')
                    ->default(false),

                Textarea::make('comment')
                    ->label('Komentaras')
                    ->rows(3)
                    ->columnSpanFull(),
            ]),
        ];
    }

    protected function userField(string $field, string $relationship, string $label, UserRole $role): Select
    {
        return Select::make($field)
            ->label($label)
            ->key(function (Get $get) use ($role): string {
                if ($role !== UserRole::Doctor) {
                    return $role->value;
                }

                $starts = filled($get('visit_starts')) ? $this->calendarDate($get('visit_starts')) : null;

                return User::isUpcomingVisit($starts) ? 'visit-doctor-upcoming' : 'visit-doctor-past';
            })
            ->relationship(
                $relationship,
                'name',
                function (Builder $query, Get $get, ?Visit $record) use ($role): Builder {
                    $query
                        ->whereJsonContains('roles', $role->value)
                        ->ordered();

                    if ($role !== UserRole::Doctor) {
                        return $query->exceptAdministrators();
                    }

                    $starts = filled($get('visit_starts')) ? $this->calendarDate($get('visit_starts')) : null;

                    return $query->forVisitChoice($starts, $record?->doctor_id);
                },
            )
            ->getOptionLabelFromRecordUsing(fn (User $record): string => $record->listedName() ?: '—')
            ->searchable(['name', 'surname'])
            ->preload()
            ->required()
            ->native(false)
            ->default(fn (): ?int => $role === UserRole::Doctor ? PanelAccess::forcedDoctorId() : PanelAccess::defaultCabinetId())
            ->disabled(fn (): bool => $role === UserRole::Doctor && PanelAccess::forcedDoctorId() !== null)
            ->dehydrated();
    }

    protected function confirmVisitClose(Action $action): Action
    {
        return $action
            ->livewire($this)
            ->close(false)
            ->requiresConfirmation()
            ->modalHeading('Uždaryti vizitą?')
            ->modalDescription('Neišsaugoti pakeitimai bus prarasti.')
            ->modalSubmitActionLabel('Uždaryti')
            ->modalCancelActionLabel('Grįžti')
            ->cancelParentActions();
    }

    protected function visitHeading(?Visit $visit): string
    {
        $name = trim((string) $visit?->customer?->displayName());

        return $name === '' ? 'Vizitas' : 'Vizitas: '.$name;
    }

    protected function calendarDate(mixed $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        return Carbon::parse($value)->timezone(config('app.timezone'));
    }
}
