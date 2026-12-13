<?php

namespace App\Filament\Resources\DiagnosisTemplates\Pages;

use App\Filament\Resources\DiagnosisTemplates\DiagnosisTemplateResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;

class CreateDiagnosisTemplate extends CreateRecord
{
    protected static string $resource = DiagnosisTemplateResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Nauja diagnozė';
    }
}
