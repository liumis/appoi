<?php

namespace App\Filament\Resources\ServiceMethods\Pages;

use App\Filament\Resources\ServiceMethods\ServiceMethodResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditServiceMethod extends EditRecord
{
    protected static string $resource = ServiceMethodResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti aptarnavimo būdą';
    }
}
