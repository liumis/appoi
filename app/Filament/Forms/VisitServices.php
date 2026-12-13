<?php

namespace App\Filament\Forms;

use App\Models\PriceItem;
use App\Models\Visit;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Str;

class VisitServices
{
    public static function tab(): Tab
    {
        return Tab::make('Paslaugos')
            ->badge(function (Get $get): ?int {
                $count = self::count($get('services'));

                return $count > 0 ? $count : null;
            })
            ->schema([
                Repeater::make('services')
                    ->hiddenLabel()
                    ->table([
                        TableColumn::make('Paslauga')->markAsRequired(),
                        TableColumn::make('Kaina')->markAsRequired()->width('9rem'),
                        TableColumn::make('Rekomenduojama')->width('11rem'),
                    ])
                    ->compact()
                    ->extraAttributes(['class' => 'visit-services'])
                    ->schema([
                        Select::make('price_item_id')
                            ->label('Paslauga')
                            ->options(fn (): array => PriceItem::query()
                                ->orderBy('position')
                                ->orderBy('name')
                                ->get()
                                ->mapWithKeys(fn (PriceItem $item): array => [
                                    $item->id => filled($item->category)
                                        ? $item->category.' · '.$item->name
                                        : $item->name,
                                ])
                                ->all())
                            ->searchable()
                            ->required()
                            ->native(false)
                            ->wrapOptionLabels(false)
                            ->live()
                            ->afterStateUpdated(function (mixed $state, Set $set): void {
                                $set('price', self::defaultPrice($state));
                            }),

                        TextInput::make('price')
                            ->label('Kaina')
                            ->numeric()
                            ->required()
                            ->minValue(0)
                            ->step(0.01)
                            ->suffix('€')
                            ->live(onBlur: true),

                        Placeholder::make('recommended_price')
                            ->hiddenLabel()
                            ->dehydrated(false)
                            ->content(fn (Get $get): string => self::recommended($get('price_item_id')))
                            ->extraAttributes(['class' => 'visit-services-range']),
                    ])
                    ->live()
                    ->defaultItems(0)
                    ->addActionLabel('Pridėti paslaugą')
                    ->reorderable(false)
                    ->columnSpanFull()
                    ->afterStateHydrated(function (Repeater $component, mixed $record): void {
                        if (! $record instanceof Visit || ! $record->exists) {
                            return;
                        }

                        $component->state(self::formState($record));
                    }),

                Placeholder::make('services_total')
                    ->hiddenLabel()
                    ->dehydrated(false)
                    ->content(fn (Get $get): string => 'Suma '.self::total($get('services')))
                    ->extraAttributes(['class' => 'visit-services-total']),

                Textarea::make('services_comment')
                    ->label('Komentaras')
                    ->rows(3)
                    ->maxLength(2000)
                    ->columnSpanFull(),
            ]);
    }

    public static function count(mixed $rows): int
    {
        if (! is_array($rows)) {
            return 0;
        }

        $count = 0;

        foreach ($rows as $row) {
            if (is_array($row) && filled($row['price_item_id'] ?? null)) {
                $count++;
            }
        }

        return $count;
    }

    public static function total(mixed $rows): string
    {
        $sum = 0.0;

        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (! is_array($row) || blank($row['price_item_id'] ?? null) || ! is_numeric($row['price'] ?? null)) {
                    continue;
                }

                $sum += (float) $row['price'];
            }
        }

        return number_format($sum, 2, ',', ' ').' €';
    }

    public static function defaultPrice(mixed $priceItemId): ?string
    {
        return self::item($priceItemId)?->default_price;
    }

    public static function recommended(mixed $priceItemId): string
    {
        $item = self::item($priceItemId);

        if (! $item) {
            return '';
        }

        $from = number_format((float) $item->price_from, 2, ',', ' ');
        $to = number_format((float) $item->price_to, 2, ',', ' ');

        return $from === $to ? $from.' €' : $from.'–'.$to.' €';
    }

    /**
     * @return array<string, array{price_item_id: int|null, price: string|null}>
     */
    public static function formState(Visit $visit): array
    {
        $state = [];

        foreach ($visit->services()->orderBy('position')->get() as $service) {
            $state[(string) Str::uuid()] = [
                'price_item_id' => $service->price_item_id,
                'price' => $service->price,
            ];
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, mixed>|null
     */
    public static function pull(array &$data): ?array
    {
        if (! array_key_exists('services', $data)) {
            return null;
        }

        $rows = $data['services'];
        unset($data['services']);

        return is_array($rows) ? array_values($rows) : [];
    }

    /**
     * @param  array<int, mixed>|null  $rows
     */
    public static function save(Visit $visit, ?array $rows): void
    {
        if ($rows === null) {
            return;
        }

        $visit->services()->delete();

        foreach (array_values($rows) as $position => $row) {
            if (! is_array($row) || blank($row['price_item_id'] ?? null)) {
                continue;
            }

            $item = self::item($row['price_item_id']);

            if (! $item) {
                continue;
            }

            $visit->services()->create([
                'price_item_id' => $item->id,
                'name' => $item->name,
                'price' => filled($row['price'] ?? null) ? $row['price'] : $item->default_price,
                'position' => $position,
            ]);
        }
    }

    private static function item(mixed $priceItemId): ?PriceItem
    {
        if (blank($priceItemId)) {
            return null;
        }

        return PriceItem::query()->find($priceItemId);
    }
}
