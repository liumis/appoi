<?php

namespace App\Filament\Resources\VisitDescriptions\Pages;

use App\Filament\Resources\VisitDescriptions\VisitDescriptionResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;

class CreateVisitDescription extends CreateRecord
{
    protected static string $resource = VisitDescriptionResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Naujas vizito aprašymas';
    }
}
