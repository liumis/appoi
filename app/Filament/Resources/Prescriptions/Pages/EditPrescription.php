<?php

namespace App\Filament\Resources\Prescriptions\Pages;

use App\Filament\Resources\Prescriptions\PrescriptionResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditPrescription extends EditRecord
{
    protected static string $resource = PrescriptionResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti vaistą';
    }
}
