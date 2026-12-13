<?php

namespace App\Filament\Resources\ServiceMethods\Pages;

use App\Filament\Resources\Concerns\ListsCatalog;
use App\Filament\Resources\ServiceMethods\ServiceMethodResource;
use Filament\Resources\Pages\ListRecords;

class ListServiceMethods extends ListRecords
{
    use ListsCatalog;

    protected static string $resource = ServiceMethodResource::class;

    protected static ?string $title = 'Aptarnavimo būdai';
}
