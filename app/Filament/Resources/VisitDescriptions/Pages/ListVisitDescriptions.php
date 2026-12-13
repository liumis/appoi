<?php

namespace App\Filament\Resources\VisitDescriptions\Pages;

use App\Filament\Resources\Concerns\SavesTableCell;
use App\Filament\Resources\VisitDescriptions\VisitDescriptionResource;
use App\Models\VisitDescription;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListVisitDescriptions extends ListRecords
{
    use SavesTableCell;

    protected static string $resource = VisitDescriptionResource::class;

    /**
     * @var array<string, list<mixed>>
     */
    private const CELL_RULES = [
        'name' => ['required', 'string', 'max:255'],
        'complaint' => ['nullable', 'string', 'max:400'],
        'anamnesis' => ['nullable', 'string', 'max:400'],
        'objective' => ['nullable', 'string', 'max:400'],
        'plan' => ['nullable', 'string', 'max:400'],
        'tests' => ['nullable', 'string', 'max:400'],
        'treatment' => ['nullable', 'string', 'max:400'],
        'recommendations' => ['nullable', 'string', 'max:400'],
        'remarks' => ['nullable', 'string', 'max:400'],
    ];

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Naujas aprašymas'),
        ];
    }

    public function saveTemplateCell(int|string $record, string $field, mixed $value): bool
    {
        return $this->saveTableCell(VisitDescription::class, $record, $field, $value, self::CELL_RULES);
    }
}
