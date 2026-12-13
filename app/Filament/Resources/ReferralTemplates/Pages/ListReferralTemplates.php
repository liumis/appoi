<?php

namespace App\Filament\Resources\ReferralTemplates\Pages;

use App\Filament\Forms\EspbiReferral;
use App\Filament\Resources\Concerns\SavesTableCell;
use App\Filament\Resources\ReferralTemplates\ReferralTemplateResource;
use App\Models\ReferralTemplate;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Validation\Rule;

class ListReferralTemplates extends ListRecords
{
    use SavesTableCell;

    protected static string $resource = ReferralTemplateResource::class;

    /**
     * @return array<string, list<mixed>>
     */
    private function cellRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', Rule::in(array_keys(EspbiReferral::typeOptions()))],
            'note' => ['required', 'string', 'max:400'],
            'complaint' => ['required', 'string', 'max:400'],
            'anamnesis' => ['required', 'string', 'max:400'],
            'objective' => ['required', 'string', 'max:400'],
            'treatment' => ['required', 'string', 'max:400'],
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Naujas siuntimas'),
        ];
    }

    public function saveTemplateCell(int|string $record, string $field, mixed $value): bool
    {
        return $this->saveTableCell(ReferralTemplate::class, $record, $field, $value, $this->cellRules());
    }
}
