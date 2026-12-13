<?php

namespace App\Filament\Resources\ArrivalEvents;

use App\Filament\Resources\ArrivalEvents\Pages\CreateArrivalEvent;
use App\Filament\Resources\ArrivalEvents\Pages\EditArrivalEvent;
use App\Filament\Resources\ArrivalEvents\Pages\ListArrivalEvents;
use App\Filament\Resources\Concerns\InteractsWithCatalog;
use App\Models\CatalogItem;
use BackedEnum;
use Filament\Resources\Resource;
use UnitEnum;

class ArrivalEventResource extends Resource
{
    use InteractsWithCatalog;

    protected static ?string $model = CatalogItem::class;

    protected static ?string $slug = 'arrival-events';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-right-circle';

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    protected static ?string $navigationParentItem = 'Nustatymai';

    protected static ?string $navigationLabel = 'Atvykimo įvykiai';

    protected static ?string $modelLabel = 'Atvykimo įvykis';

    protected static ?string $pluralModelLabel = 'Atvykimo įvykiai';

    protected static ?string $breadcrumb = 'Atvykimo įvykiai';

    protected static ?int $navigationSort = 2;

    public static function catalog(): string
    {
        return CatalogItem::ARRIVAL_EVENT;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListArrivalEvents::route('/'),
            'create' => CreateArrivalEvent::route('/create'),
            'edit' => EditArrivalEvent::route('/{record}/edit'),
        ];
    }
}
