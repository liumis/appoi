<?php

namespace App\Filament\Resources\PriceItems\Pages;

use App\Filament\Resources\PriceItems\PriceItemResource;
use App\Models\PriceItem;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;

class CreatePriceItem extends CreateRecord
{
    protected static string $resource = PriceItemResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Nauja kaina';
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['category_position'] = PriceItem::categoryPosition((string) $data['category']);
        $data['position'] = ((int) PriceItem::query()->max('position')) + 1;

        return $data;
    }
}
