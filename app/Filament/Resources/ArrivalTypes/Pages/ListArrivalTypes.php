<?php

namespace App\Filament\Resources\ArrivalTypes\Pages;

use App\Filament\Resources\ArrivalTypes\ArrivalTypeResource;
use App\Filament\Resources\Concerns\ListsCatalog;
use Filament\Resources\Pages\ListRecords;

class ListArrivalTypes extends ListRecords
{
    use ListsCatalog;

    protected static string $resource = ArrivalTypeResource::class;

    protected static ?string $title = 'Atvykimo tipai';
}
