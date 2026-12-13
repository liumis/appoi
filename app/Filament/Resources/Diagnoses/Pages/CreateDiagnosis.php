<?php

namespace App\Filament\Resources\Diagnoses\Pages;

use App\Filament\Resources\Diagnoses\DiagnosisResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;

class CreateDiagnosis extends CreateRecord
{
    protected static string $resource = DiagnosisResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Nauja diagnozė';
    }
}
