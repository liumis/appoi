<?php

namespace App\Filament\Resources\Prescriptions\Pages;

use App\Filament\Resources\Concerns\EditsEsveikataName;
use App\Filament\Resources\Concerns\UpdatesFromEsveikata;
use App\Filament\Resources\Prescriptions\PrescriptionResource;
use App\Services\Espbi\CatalogSync;
use Filament\Resources\Pages\ListRecords;

class ListPrescriptions extends ListRecords
{
    use EditsEsveikataName;
    use UpdatesFromEsveikata;

    protected static string $resource = PrescriptionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->esveikataSyncAction(),
        ];
    }

    protected function syncCatalog(CatalogSync $sync): array
    {
        return $sync->prescriptions();
    }
}
