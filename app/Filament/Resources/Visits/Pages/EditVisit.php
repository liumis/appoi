<?php

namespace App\Filament\Resources\Visits\Pages;

use App\Filament\Forms\PatientReminder;
use App\Filament\Forms\TemplateSave;
use App\Filament\Forms\VisitServices;
use App\Filament\Resources\Visits\VisitResource;
use App\Models\Visit;
use App\Services\Espbi\PrepareVisitArrival;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditVisit extends EditRecord
{
    protected static string $resource = VisitResource::class;

    public function getTitle(): string|Htmlable
    {
        $name = trim((string) $this->getRecord()->customer?->displayName());

        return $name === '' ? 'Vizitas' : 'Vizitas: '.$name;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $record = $this->getRecord();

        return $record instanceof Visit ? $record->summary() : null;
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()
            ->requiresConfirmation()
            ->modalHeading('Uždaryti vizitą?')
            ->modalDescription('Neišsaugoti pakeitimai bus prarasti.')
            ->modalSubmitActionLabel('Uždaryti')
            ->modalCancelActionLabel('Grįžti');
    }

    /**
     * @var array{reminder_on: mixed, reminder: ?string}|null
     */
    protected ?array $patientReminder = null;

    /**
     * @var array<int, mixed>|null
     */
    protected ?array $visitServices = null;

    protected int $savedTemplates = 0;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        if ($record instanceof Visit) {
            $data = [
                ...$data,
                ...PrepareVisitArrival::formState($record),
            ];
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->patientReminder = PatientReminder::pull($data);
        $this->visitServices = VisitServices::pull($data);
        $this->savedTemplates = TemplateSave::pull($data);

        return $data;
    }

    protected function afterSave(): void
    {
        PatientReminder::save($this->record->customer_id, $this->patientReminder ?? [
            'reminder_on' => null,
            'reminder' => null,
            'reminder_doctor_id' => null,
        ]);
        VisitServices::save($this->record, $this->visitServices);
        TemplateSave::announce($this->savedTemplates);
        TemplateSave::clear($this);

        $state = $this->form->getRawState();
        $state = is_array($state) ? $state : $state->toArray();
        app(PrepareVisitArrival::class)->storeChoices($this->record, $state);
        app(PrepareVisitArrival::class)->afterClinicalSave($this->record, $state);
    }
}
