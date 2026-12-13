<?php

namespace App\Filament\Resources\DiagnosisTypes\Pages;

use App\Filament\Resources\Concerns\ListsCatalog;
use App\Filament\Resources\DiagnosisTypes\DiagnosisTypeResource;
use Filament\Resources\Pages\ListRecords;

class ListDiagnosisTypes extends ListRecords
{
    use ListsCatalog;

    protected static string $resource = DiagnosisTypeResource::class;

    protected static ?string $title = 'Diagnozės tipai';
}
