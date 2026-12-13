<?php

namespace App\Filament\Resources\ArrivalTemplates\Pages;

use App\Filament\Resources\ArrivalTemplates\ArrivalTemplateResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;

class CreateArrivalTemplate extends CreateRecord
{
    protected static string $resource = ArrivalTemplateResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Naujas atvykimas';
    }
}
