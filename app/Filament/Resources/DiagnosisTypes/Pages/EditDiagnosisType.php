<?php

namespace App\Filament\Resources\DiagnosisTypes\Pages;

use App\Filament\Resources\DiagnosisTypes\DiagnosisTypeResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditDiagnosisType extends EditRecord
{
    protected static string $resource = DiagnosisTypeResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti diagnozės tipą';
    }
}
