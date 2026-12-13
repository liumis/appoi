<?php

namespace App\Filament\Resources\VisitTypes\Pages;

use App\Filament\Resources\VisitTypes\VisitTypeResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditVisitType extends EditRecord
{
    protected static string $resource = VisitTypeResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti vizito tipą';
    }
}
