<?php

namespace App\Filament\Resources\Concerns;

use App\Services\Espbi\CatalogSync;

trait ListsCatalog
{
    use EditsEsveikataName;
    use UpdatesFromEsveikata;

    protected function getHeaderActions(): array
    {
        return [
            $this->esveikataSyncAction(),
        ];
    }

    protected function syncCatalog(CatalogSync $sync): array
    {
        $resource = static::getResource();

        return $sync->catalog($resource::catalog());
    }
}
