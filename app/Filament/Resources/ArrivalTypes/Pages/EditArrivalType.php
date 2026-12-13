<?php

namespace App\Filament\Resources\ArrivalTypes\Pages;

use App\Filament\Resources\ArrivalTypes\ArrivalTypeResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditArrivalType extends EditRecord
{
    protected static string $resource = ArrivalTypeResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti atvykimo tipą';
    }
}
