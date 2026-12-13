<?php

namespace App\Filament\Resources\Notes\Pages;

use App\Filament\Resources\Notes\NoteResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditNote extends EditRecord
{
    protected static string $resource = NoteResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti užrašą';
    }
}
