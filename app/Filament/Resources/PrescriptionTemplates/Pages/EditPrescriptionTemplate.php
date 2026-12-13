<?php

namespace App\Filament\Resources\PrescriptionTemplates\Pages;

use App\Filament\Resources\PrescriptionTemplates\PrescriptionTemplateResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditPrescriptionTemplate extends EditRecord
{
    protected static string $resource = PrescriptionTemplateResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti receptą';
    }
}
