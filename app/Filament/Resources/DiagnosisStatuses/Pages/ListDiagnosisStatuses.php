<?php

namespace App\Filament\Resources\DiagnosisStatuses\Pages;

use App\Filament\Resources\Concerns\ListsCatalog;
use App\Filament\Resources\DiagnosisStatuses\DiagnosisStatusResource;
use Filament\Resources\Pages\ListRecords;

class ListDiagnosisStatuses extends ListRecords
{
    use ListsCatalog;

    protected static string $resource = DiagnosisStatusResource::class;

    protected static ?string $title = 'Diagnozės būsenos';
}
