<?php

namespace App\Filament\Resources\ArrivalTemplates\Pages;

use App\Filament\Resources\ArrivalTemplates\ArrivalTemplateResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditArrivalTemplate extends EditRecord
{
    protected static string $resource = ArrivalTemplateResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti atvykimą';
    }
}
