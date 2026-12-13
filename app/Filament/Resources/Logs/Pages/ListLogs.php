<?php

namespace App\Filament\Resources\Logs\Pages;

use App\Filament\Resources\Logs\LogResource;
use Filament\Resources\Pages\ListRecords;

class ListLogs extends ListRecords
{
    protected static string $resource = LogResource::class;

    public function getSubheading(): ?string
    {
        return 'Prisijungimai ir e.sveikatos veiksmai: vartotojas, laikas, IP, naršyklė ir ar pavyko.';
    }
}
