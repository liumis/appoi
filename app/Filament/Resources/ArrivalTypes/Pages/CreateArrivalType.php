<?php

namespace App\Filament\Resources\ArrivalTypes\Pages;

use App\Filament\Resources\ArrivalTypes\ArrivalTypeResource;
use App\Filament\Resources\Concerns\CreateCatalogRecord;
use Illuminate\Contracts\Support\Htmlable;

class CreateArrivalType extends CreateCatalogRecord
{
    protected static string $resource = ArrivalTypeResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Naujas atvykimo tipas';
    }
}
