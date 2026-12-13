<?php

namespace App\Filament\Resources\PrescriptionTypes\Pages;

use App\Filament\Resources\Concerns\ListsCatalog;
use App\Filament\Resources\PrescriptionTypes\PrescriptionTypeResource;
use Filament\Resources\Pages\ListRecords;

class ListPrescriptionTypes extends ListRecords
{
    use ListsCatalog;

    protected static string $resource = PrescriptionTypeResource::class;

    protected static ?string $title = 'Receptų tipai';
}
