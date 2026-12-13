<?php

namespace App\Filament\Resources\DiagnosisTemplates\Pages;

use App\Filament\Forms\EspbiDiagnosis;
use App\Filament\Resources\Concerns\SavesTableCell;
use App\Filament\Resources\DiagnosisTemplates\DiagnosisTemplateResource;
use App\Models\CatalogItem;
use App\Models\DiagnosisTemplate;
use App\Services\Espbi\EspbiCatalog;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Validation\Rule;

class ListDiagnosisTemplates extends ListRecords
{
    use SavesTableCell;

    protected static string $resource = DiagnosisTemplateResource::class;

    /**
     * @return array<string, list<mixed>>
     */
    private function cellRules(): array
    {
        $catalog = app(EspbiCatalog::class);

        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', Rule::in(array_keys(EspbiDiagnosis::codeOptions()))],
            'type' => ['required', 'string', Rule::in(array_keys(EspbiDiagnosis::catalogOptions(CatalogItem::DIAGNOSIS_TYPE, $catalog->diagnosisTypes())))],
            'status' => ['required', 'string', Rule::in(array_keys(EspbiDiagnosis::catalogOptions(CatalogItem::DIAGNOSIS_STATUS, $catalog->clinicalStatuses())))],
            'verification' => ['required', 'string', Rule::in(array_keys(EspbiDiagnosis::catalogOptions(CatalogItem::DIAGNOSIS_VERIFICATION, $catalog->verificationStatuses())))],
            'severity' => ['nullable', 'string', Rule::in(array_keys(EspbiDiagnosis::catalogOptions(CatalogItem::DIAGNOSIS_SEVERITY, $catalog->severities())))],
            'notes' => ['nullable', 'string', 'max:400'],
            'circumstances' => ['nullable', 'string', 'max:400'],
            'complaint' => ['required', 'string', 'max:400'],
            'anamnesis' => ['required', 'string', 'max:400'],
            'objective' => ['required', 'string', 'max:400'],
            'treatment' => ['required', 'string', 'max:400'],
            'recommendations' => ['required', 'string', 'max:400'],
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Nauja diagnozė'),
        ];
    }

    public function saveTemplateCell(int|string $record, string $field, mixed $value): bool
    {
        return $this->saveTableCell(DiagnosisTemplate::class, $record, $field, $value, $this->cellRules());
    }
}
