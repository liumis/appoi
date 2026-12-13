<?php

namespace App\Filament\Resources\Visits\Pages;

use App\Filament\Forms\PatientReminder;
use App\Filament\Forms\TemplateSave;
use App\Filament\Forms\VisitServices;
use App\Filament\Resources\Visits\VisitResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;

class CreateVisit extends CreateRecord
{
    protected static string $resource = VisitResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Naujas vizitas';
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
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->patientReminder = PatientReminder::pull($data);
        $this->visitServices = VisitServices::pull($data);
        $this->savedTemplates = TemplateSave::pull($data);
        $data['author_id'] = auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        PatientReminder::save($this->record->customer_id, $this->patientReminder ?? [
            'reminder_on' => null,
            'reminder' => null,
            'reminder_doctor_id' => null,
        ]);
        VisitServices::save($this->record, $this->visitServices);
        TemplateSave::announce($this->savedTemplates);
        TemplateSave::clear($this);
    }
}
