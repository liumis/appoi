<?php

namespace App\Filament\Resources\ReferralTemplates\Pages;

use App\Filament\Resources\ReferralTemplates\ReferralTemplateResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditReferralTemplate extends EditRecord
{
    protected static string $resource = ReferralTemplateResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti siuntimą';
    }
}
