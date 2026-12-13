<?php

namespace App\Filament\Resources\VisitTypes\Pages;

use App\Filament\Resources\VisitTypes\VisitTypeResource;
use App\Models\VisitType;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Validator;

class ListVisitTypes extends ListRecords
{
    protected static string $resource = VisitTypeResource::class;

    /**
     * @var array<string, list<mixed>>
     */
    private const CELL_RULES = [
        'name' => ['required', 'string', 'max:255'],
        'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        'default_time' => ['required', 'integer', 'min:1', 'max:1440'],
        'non_functional' => ['required', 'boolean'],
    ];

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Naujas tipas'),
        ];
    }

    public function saveVisitTypeCell(int|string $record, string $field, mixed $value): bool
    {
        if (! array_key_exists($field, self::CELL_RULES)) {
            return false;
        }

        $visitType = VisitType::query()->findOrFail($record);

        if (is_string($value)) {
            $value = trim($value);

            if ($value === '') {
                $value = null;
            }
        }

        $validator = Validator::make(
            [$field => $value],
            [$field => self::CELL_RULES[$field]],
        );

        if ($validator->fails()) {
            Notification::make()
                ->title($validator->errors()->first())
                ->danger()
                ->send();

            return false;
        }

        $visitType->update($validator->validated());

        return true;
    }
}
