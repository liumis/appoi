<?php

namespace App\Filament\Resources\DiagnosisStatuses\Pages;

use App\Filament\Resources\Concerns\CreateCatalogRecord;
use App\Filament\Resources\DiagnosisStatuses\DiagnosisStatusResource;
use Illuminate\Contracts\Support\Htmlable;

class CreateDiagnosisStatus extends CreateCatalogRecord
{
    protected static string $resource = DiagnosisStatusResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Nauja diagnozės būsena';
    }
}
