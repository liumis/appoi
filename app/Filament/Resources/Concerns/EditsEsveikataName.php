<?php

namespace App\Filament\Resources\Concerns;

use App\Models\CatalogItem;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;

trait EditsEsveikataName
{
    public function saveEsveikataName(int|string $record, string $field, mixed $value): bool
    {
        if ($field !== 'name') {
            return false;
        }

        $value = trim((string) $value);

        if ($value === '') {
            Notification::make()->title('Pavadinimas būtinas.')->danger()->send();

            return false;
        }

        if (mb_strlen($value) > 2000) {
            Notification::make()->title('Pavadinimas per ilgas.')->danger()->send();

            return false;
        }

        $model = static::getResource()::getModel();
        $row = $model::query()->find($record);

        if (! $row instanceof Model) {
            return false;
        }

        if ($row instanceof CatalogItem && $row->catalog !== static::getResource()::catalog()) {
            return false;
        }

        $row->update(['name' => $value]);

        return true;
    }
}
