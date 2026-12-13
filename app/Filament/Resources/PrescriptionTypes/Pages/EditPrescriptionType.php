<?php

namespace App\Filament\Resources\PrescriptionTypes\Pages;

use App\Filament\Resources\PrescriptionTypes\PrescriptionTypeResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditPrescriptionType extends EditRecord
{
    protected static string $resource = PrescriptionTypeResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti recepto tipą';
    }
}
