<?php

namespace App\Filament\Resources\DiagnosisVerifications\Pages;

use App\Filament\Resources\DiagnosisVerifications\DiagnosisVerificationResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditDiagnosisVerification extends EditRecord
{
    protected static string $resource = DiagnosisVerificationResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti diagnozės tikrumą';
    }
}
