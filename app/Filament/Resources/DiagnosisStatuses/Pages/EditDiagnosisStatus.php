<?php

namespace App\Filament\Resources\DiagnosisStatuses\Pages;

use App\Filament\Resources\DiagnosisStatuses\DiagnosisStatusResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditDiagnosisStatus extends EditRecord
{
    protected static string $resource = DiagnosisStatusResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti diagnozės būseną';
    }
}
