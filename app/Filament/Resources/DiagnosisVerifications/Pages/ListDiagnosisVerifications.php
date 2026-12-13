<?php

namespace App\Filament\Resources\DiagnosisVerifications\Pages;

use App\Filament\Resources\Concerns\ListsCatalog;
use App\Filament\Resources\DiagnosisVerifications\DiagnosisVerificationResource;
use Filament\Resources\Pages\ListRecords;

class ListDiagnosisVerifications extends ListRecords
{
    use ListsCatalog;

    protected static string $resource = DiagnosisVerificationResource::class;

    protected static ?string $title = 'Diagnozės tikrumai';
}
