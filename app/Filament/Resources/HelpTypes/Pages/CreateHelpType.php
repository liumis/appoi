<?php

namespace App\Filament\Resources\HelpTypes\Pages;

use App\Filament\Resources\Concerns\CreateCatalogRecord;
use App\Filament\Resources\HelpTypes\HelpTypeResource;
use Illuminate\Contracts\Support\Htmlable;

class CreateHelpType extends CreateCatalogRecord
{
    protected static string $resource = HelpTypeResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Naujas pagalbos tipas';
    }
}
