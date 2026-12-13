<?php

namespace App\Filament\Resources\VisitDescriptions\Pages;

use App\Filament\Resources\VisitDescriptions\VisitDescriptionResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditVisitDescription extends EditRecord
{
    protected static string $resource = VisitDescriptionResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti vizito aprašymą';
    }
}
