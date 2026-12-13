<?php

namespace App\Filament\Resources\Diagnoses\Pages;

use App\Filament\Resources\Concerns\EditsEsveikataName;
use App\Filament\Resources\Concerns\UpdatesFromEsveikata;
use App\Filament\Resources\Diagnoses\DiagnosisResource;
use App\Services\Espbi\CatalogSync;
use Filament\Resources\Pages\ListRecords;

class ListDiagnoses extends ListRecords
{
    use EditsEsveikataName;
    use UpdatesFromEsveikata;

    protected static string $resource = DiagnosisResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->esveikataSyncAction(),
        ];
    }

    protected function syncCatalog(CatalogSync $sync): array
    {
        return $sync->diagnoses();
    }
}
