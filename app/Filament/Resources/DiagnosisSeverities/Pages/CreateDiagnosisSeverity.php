<?php

namespace App\Filament\Resources\DiagnosisSeverities\Pages;

use App\Filament\Resources\Concerns\CreateCatalogRecord;
use App\Filament\Resources\DiagnosisSeverities\DiagnosisSeverityResource;
use Illuminate\Contracts\Support\Htmlable;

class CreateDiagnosisSeverity extends CreateCatalogRecord
{
    protected static string $resource = DiagnosisSeverityResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Naujas diagnozės sunkumas';
    }
}
