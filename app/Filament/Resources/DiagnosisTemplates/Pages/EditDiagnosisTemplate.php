<?php

namespace App\Filament\Resources\DiagnosisTemplates\Pages;

use App\Filament\Resources\DiagnosisTemplates\DiagnosisTemplateResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditDiagnosisTemplate extends EditRecord
{
    protected static string $resource = DiagnosisTemplateResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti diagnozę';
    }
}
