<?php

namespace App\Filament\Resources\HelpTypes\Pages;

use App\Filament\Resources\Concerns\ListsCatalog;
use App\Filament\Resources\HelpTypes\HelpTypeResource;
use Filament\Resources\Pages\ListRecords;

class ListHelpTypes extends ListRecords
{
    use ListsCatalog;

    protected static string $resource = HelpTypeResource::class;

    protected static ?string $title = 'Pagalbos tipai';
}
