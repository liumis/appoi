<?php

namespace App\Filament\Resources\ArrivalTypes;

use App\Filament\Resources\ArrivalTypes\Pages\CreateArrivalType;
use App\Filament\Resources\ArrivalTypes\Pages\EditArrivalType;
use App\Filament\Resources\ArrivalTypes\Pages\ListArrivalTypes;
use App\Filament\Resources\Concerns\InteractsWithCatalog;
use App\Models\CatalogItem;
use BackedEnum;
use Filament\Resources\Resource;
use UnitEnum;

class ArrivalTypeResource extends Resource
{
    use InteractsWithCatalog;

    protected static ?string $model = CatalogItem::class;

    protected static ?string $slug = 'arrival-types';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    protected static ?string $navigationParentItem = 'Nustatymai';

    protected static ?string $navigationLabel = 'Atvykimo tipai';

    protected static ?string $modelLabel = 'Atvykimo tipas';

    protected static ?string $pluralModelLabel = 'Atvykimo tipai';

    protected static ?string $breadcrumb = 'Atvykimo tipai';

    protected static ?int $navigationSort = 3;

    public static function catalog(): string
    {
        return CatalogItem::ARRIVAL_TYPE;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListArrivalTypes::route('/'),
            'create' => CreateArrivalType::route('/create'),
            'edit' => EditArrivalType::route('/{record}/edit'),
        ];
    }
}
