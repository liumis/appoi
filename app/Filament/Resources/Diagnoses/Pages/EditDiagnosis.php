<?php

namespace App\Filament\Resources\Diagnoses\Pages;

use App\Filament\Resources\Diagnoses\DiagnosisResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditDiagnosis extends EditRecord
{
    protected static string $resource = DiagnosisResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti diagnozę';
    }
}
