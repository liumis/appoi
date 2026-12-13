<?php

namespace App\Filament\Resources\SmsDevices\Pages;

use App\Filament\Resources\SmsDevices\SmsDeviceResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditSmsDevice extends EditRecord
{
    protected static string $resource = SmsDeviceResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti SMS įrenginį';
    }
}
