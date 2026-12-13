<?php

namespace App\Filament\Resources\Concerns;

use Filament\Resources\Pages\CreateRecord;

abstract class CreateCatalogRecord extends CreateRecord
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $resource = static::getResource();
        $data['catalog'] = $resource::catalog();

        return $data;
    }
}
