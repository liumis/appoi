<?php

namespace App\Filament\Resources\DiagnosisVerifications\Pages;

use App\Filament\Resources\Concerns\CreateCatalogRecord;
use App\Filament\Resources\DiagnosisVerifications\DiagnosisVerificationResource;
use Illuminate\Contracts\Support\Htmlable;

class CreateDiagnosisVerification extends CreateCatalogRecord
{
    protected static string $resource = DiagnosisVerificationResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Naujas diagnozės tikrumas';
    }
}
