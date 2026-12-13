<?php

namespace App\Filament\Resources\ArrivalEvents\Pages;

use App\Filament\Resources\ArrivalEvents\ArrivalEventResource;
use App\Filament\Resources\Concerns\ListsCatalog;
use Filament\Resources\Pages\ListRecords;

class ListArrivalEvents extends ListRecords
{
    use ListsCatalog;

    protected static string $resource = ArrivalEventResource::class;

    protected static ?string $title = 'Atvykimo įvykiai';
}
