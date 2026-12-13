<?php

namespace App\Filament\Resources\ServiceMethods\Pages;

use App\Filament\Resources\Concerns\CreateCatalogRecord;
use App\Filament\Resources\ServiceMethods\ServiceMethodResource;
use Illuminate\Contracts\Support\Htmlable;

class CreateServiceMethod extends CreateCatalogRecord
{
    protected static string $resource = ServiceMethodResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Naujas aptarnavimo būdas';
    }
}
