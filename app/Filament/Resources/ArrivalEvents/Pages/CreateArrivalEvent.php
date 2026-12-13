<?php

namespace App\Filament\Resources\ArrivalEvents\Pages;

use App\Filament\Resources\ArrivalEvents\ArrivalEventResource;
use App\Filament\Resources\Concerns\CreateCatalogRecord;
use Illuminate\Contracts\Support\Htmlable;

class CreateArrivalEvent extends CreateCatalogRecord
{
    protected static string $resource = ArrivalEventResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Naujas atvykimo įvykis';
    }
}
