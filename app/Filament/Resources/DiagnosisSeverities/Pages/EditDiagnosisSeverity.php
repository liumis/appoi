<?php

namespace App\Filament\Resources\DiagnosisSeverities\Pages;

use App\Filament\Resources\DiagnosisSeverities\DiagnosisSeverityResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditDiagnosisSeverity extends EditRecord
{
    protected static string $resource = DiagnosisSeverityResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti diagnozės sunkumą';
    }
}
