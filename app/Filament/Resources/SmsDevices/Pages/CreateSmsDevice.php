<?php

namespace App\Filament\Resources\SmsDevices\Pages;

use App\Filament\Resources\SmsDevices\SmsDeviceResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;

class CreateSmsDevice extends CreateRecord
{
    protected static string $resource = SmsDeviceResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Naujas SMS įrenginys';
    }
}
