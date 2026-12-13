<?php

namespace App\Filament\Resources\PriceItems\Pages;

use App\Filament\Resources\PriceItems\PriceItemResource;
use App\Models\PriceItem;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Validator;

class ListPriceItems extends ListRecords
{
    protected static string $resource = PriceItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Nauja kaina'),
        ];
    }

    public function savePriceCell(int|string $record, string $field, mixed $value): bool
    {
        $item = PriceItem::query()->findOrFail($record);

        if (is_string($value)) {
            $value = trim($value);
        }

        if (in_array($field, ['default_price'], true)) {
            $value = $this->normalizeMoney($value);
        }

        $rules = match ($field) {
            'category', 'name' => ['required', 'string', 'max:255'],
            'default_price' => ['required', 'numeric', 'min:0', 'gte:'.$item->price_from, 'lte:'.$item->price_to],
            default => null,
        };

        if ($rules === null) {
            return false;
        }

        $validator = Validator::make(
            [$field => $value],
            [$field => $rules],
            [
                'default_price.gte' => 'Numatytoji kaina turi patekti į rėžius.',
                'default_price.lte' => 'Numatytoji kaina turi patekti į rėžius.',
            ],
        );

        if ($validator->fails()) {
            Notification::make()
                ->title($validator->errors()->first())
                ->danger()
                ->send();

            return false;
        }

        $data = $validator->validated();

        if ($field === 'category') {
            $data['category_position'] = PriceItem::categoryPosition((string) $data['category']);
        }

        $item->update($data);

        if ($field === 'category') {
            $this->resetTable();
        }

        return true;
    }

    public function savePriceRange(int|string $record, mixed $from, mixed $to): bool
    {
        $item = PriceItem::query()->findOrFail($record);
        $from = $this->normalizeMoney($from);
        $to = $this->normalizeMoney($to);

        $validator = Validator::make(
            ['price_from' => $from, 'price_to' => $to],
            [
                'price_from' => ['required', 'numeric', 'min:0'],
                'price_to' => ['required', 'numeric', 'min:0', 'gte:price_from'],
            ],
            [
                'price_to.gte' => 'Kaina iki negali būti mažesnė už kainą nuo.',
            ],
        );

        if ($validator->fails()) {
            Notification::make()
                ->title($validator->errors()->first())
                ->danger()
                ->send();

            return false;
        }

        $data = $validator->validated();
        $default = (float) $item->default_price;

        if ($default < (float) $data['price_from'] || $default > (float) $data['price_to']) {
            Notification::make()
                ->title('Numatytoji kaina turi patekti į rėžius.')
                ->danger()
                ->send();

            return false;
        }

        $item->update($data);

        return true;
    }

    private function normalizeMoney(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = str_replace([' ', "\u{00A0}"], '', trim($value));
        $value = str_replace(',', '.', $value);

        return $value === '' ? null : $value;
    }
}
