<?php

namespace App\Filament\Resources\PrescriptionTemplates\Pages;

use App\Filament\Resources\PrescriptionTemplates\PrescriptionTemplateResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;

class CreatePrescriptionTemplate extends CreateRecord
{
    protected static string $resource = PrescriptionTemplateResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Naujas receptas';
    }
}
