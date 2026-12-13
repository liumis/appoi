<?php

namespace App\Filament\Resources\PrescriptionTemplates\Pages;

use App\Filament\Forms\EspbiPrescription;
use App\Filament\Resources\Concerns\SavesTableCell;
use App\Filament\Resources\PrescriptionTemplates\PrescriptionTemplateResource;
use App\Models\PrescriptionTemplate;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Validation\Rule;

class ListPrescriptionTemplates extends ListRecords
{
    use SavesTableCell;

    protected static string $resource = PrescriptionTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Naujas receptas'),
        ];
    }

    public function saveTemplateCell(int|string $record, string $field, mixed $value): bool
    {
        return $this->saveTableCell(PrescriptionTemplate::class, $record, $field, $value, [
            'type' => ['required', 'string', Rule::in(array_keys(EspbiPrescription::typeOptions()))],
            'name' => ['required', 'string', 'max:255'],
            'dosage' => ['required', 'string', 'max:400'],
        ]);
    }
}
