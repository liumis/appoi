<?php

namespace App\Filament\Resources\Prescriptions\Pages;

use App\Filament\Resources\Prescriptions\PrescriptionResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;

class CreatePrescription extends CreateRecord
{
    protected static string $resource = PrescriptionResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Naujas vaistas';
    }
}
