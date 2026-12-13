<?php

namespace App\Filament\Resources\ArrivalTemplates\Pages;

use App\Filament\Resources\ArrivalTemplates\ArrivalTemplateResource;
use App\Filament\Resources\Concerns\SavesTableCell;
use App\Models\ArrivalTemplate;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Validation\Rule;

class ListArrivalTemplates extends ListRecords
{
    use SavesTableCell;

    protected static string $resource = ArrivalTemplateResource::class;

    /**
     * @return array<string, list<mixed>>
     */
    private function cellRules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
        ];

        foreach (array_keys(ArrivalTemplateResource::fields()) as $field) {
            $rules[$field] = [
                ArrivalTemplateResource::isRequired($field) ? 'required' : 'nullable',
                'string',
                Rule::in(array_keys(ArrivalTemplateResource::fieldOptions($field))),
            ];
        }

        return $rules;
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Naujas atvykimas'),
        ];
    }

    public function saveTemplateCell(int|string $record, string $field, mixed $value): bool
    {
        return $this->saveTableCell(ArrivalTemplate::class, $record, $field, $value, $this->cellRules());
    }
}
