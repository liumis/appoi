<?php

namespace App\Filament\Resources\VisitTypes\Pages;

use App\Filament\Resources\VisitTypes\VisitTypeResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;

class CreateVisitType extends CreateRecord
{
    protected static string $resource = VisitTypeResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Naujas vizito tipas';
    }
}
