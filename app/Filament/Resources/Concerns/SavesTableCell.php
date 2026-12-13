<?php

namespace App\Filament\Resources\Concerns;

use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;

trait SavesTableCell
{
    /**
     * @param  class-string<Model>  $model
     * @param  array<string, list<mixed>>  $rules
     */
    protected function saveTableCell(string $model, int|string $record, string $field, mixed $value, array $rules): bool
    {
        if (! array_key_exists($field, $rules)) {
            return false;
        }

        $row = $model::query()->findOrFail($record);

        if (is_string($value)) {
            $value = trim($value);

            if ($value === '') {
                $value = null;
            }
        }

        $validator = Validator::make(
            [$field => $value],
            [$field => $rules[$field]],
        );

        if ($validator->fails()) {
            Notification::make()
                ->title($validator->errors()->first())
                ->danger()
                ->send();

            return false;
        }

        $row->update($validator->validated());

        return true;
    }
}
