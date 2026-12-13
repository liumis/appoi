<?php

namespace App\Filament\Resources\HelpTypes\Pages;

use App\Filament\Resources\HelpTypes\HelpTypeResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditHelpType extends EditRecord
{
    protected static string $resource = HelpTypeResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti pagalbos tipą';
    }
}
