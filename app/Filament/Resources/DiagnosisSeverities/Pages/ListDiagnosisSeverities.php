<?php

namespace App\Filament\Resources\DiagnosisSeverities\Pages;

use App\Filament\Resources\Concerns\ListsCatalog;
use App\Filament\Resources\DiagnosisSeverities\DiagnosisSeverityResource;
use Filament\Resources\Pages\ListRecords;

class ListDiagnosisSeverities extends ListRecords
{
    use ListsCatalog;

    protected static string $resource = DiagnosisSeverityResource::class;

    protected static ?string $title = 'Diagnozės sunkumai';
}
