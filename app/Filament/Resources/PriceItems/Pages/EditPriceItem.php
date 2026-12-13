<?php

namespace App\Filament\Resources\PriceItems\Pages;

use App\Filament\Resources\PriceItems\PriceItemResource;
use App\Models\PriceItem;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditPriceItem extends EditRecord
{
    protected static string $resource = PriceItemResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Redaguoti kainą';
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['category_position'] = PriceItem::categoryPosition((string) $data['category']);

        return $data;
    }
}
