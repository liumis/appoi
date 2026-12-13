<?php

namespace App\Filament\Resources\ArrivalEvents\Pages;

use App\Filament\Resources\ArrivalEvents\ArrivalEventResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditArrivalEvent extends EditRecord
{
    protected static string $resource = ArrivalEventResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti atvykimo įvykį';
    }
}
