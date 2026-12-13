<?php

namespace App\Filament\Resources\ReferralTypes\Pages;

use App\Filament\Resources\Concerns\ListsCatalog;
use App\Filament\Resources\ReferralTypes\ReferralTypeResource;
use Filament\Resources\Pages\ListRecords;

class ListReferralTypes extends ListRecords
{
    use ListsCatalog;

    protected static string $resource = ReferralTypeResource::class;

    protected static ?string $title = 'Siuntimų tipai';
}
