<?php

namespace App\Filament\Resources\ReferralTypes\Pages;

use App\Filament\Resources\Concerns\CreateCatalogRecord;
use App\Filament\Resources\ReferralTypes\ReferralTypeResource;
use Illuminate\Contracts\Support\Htmlable;

class CreateReferralType extends CreateCatalogRecord
{
    protected static string $resource = ReferralTypeResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Naujas siuntimo tipas';
    }
}
