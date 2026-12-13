<?php

namespace App\Filament\Resources\ReferralTemplates\Pages;

use App\Filament\Resources\ReferralTemplates\ReferralTemplateResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;

class CreateReferralTemplate extends CreateRecord
{
    protected static string $resource = ReferralTemplateResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Naujas siuntimas';
    }
}
