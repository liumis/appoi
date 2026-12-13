<?php

namespace App\Filament\Resources\SmsDevices\Pages;

use App\Filament\Resources\SmsDevices\SmsDeviceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSmsDevices extends ListRecords
{
    protected static string $resource = SmsDeviceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Naujas įrenginys'),
        ];
    }
}
