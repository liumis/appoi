<?php

namespace App\Filament\Resources\PrescriptionTypes\Pages;

use App\Filament\Resources\Concerns\CreateCatalogRecord;
use App\Filament\Resources\PrescriptionTypes\PrescriptionTypeResource;
use Illuminate\Contracts\Support\Htmlable;

class CreatePrescriptionType extends CreateCatalogRecord
{
    protected static string $resource = PrescriptionTypeResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Naujas recepto tipas';
    }
}
