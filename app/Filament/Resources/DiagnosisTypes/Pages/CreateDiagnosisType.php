<?php

namespace App\Filament\Resources\DiagnosisTypes\Pages;

use App\Filament\Resources\Concerns\CreateCatalogRecord;
use App\Filament\Resources\DiagnosisTypes\DiagnosisTypeResource;
use Illuminate\Contracts\Support\Htmlable;

class CreateDiagnosisType extends CreateCatalogRecord
{
    protected static string $resource = DiagnosisTypeResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Naujas diagnozės tipas';
    }
}
