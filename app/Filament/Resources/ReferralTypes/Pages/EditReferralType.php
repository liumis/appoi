<?php

namespace App\Filament\Resources\ReferralTypes\Pages;

use App\Filament\Resources\ReferralTypes\ReferralTypeResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditReferralType extends EditRecord
{
    protected static string $resource = ReferralTypeResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti siuntimo tipą';
    }
}
