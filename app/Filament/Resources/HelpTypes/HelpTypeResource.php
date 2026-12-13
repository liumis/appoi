<?php

namespace App\Filament\Resources\HelpTypes;

use App\Filament\Resources\Concerns\InteractsWithCatalog;
use App\Filament\Resources\HelpTypes\Pages\CreateHelpType;
use App\Filament\Resources\HelpTypes\Pages\EditHelpType;
use App\Filament\Resources\HelpTypes\Pages\ListHelpTypes;
use App\Models\CatalogItem;
use BackedEnum;
use Filament\Resources\Resource;
use UnitEnum;

class HelpTypeResource extends Resource
{
    use InteractsWithCatalog;

    protected static ?string $model = CatalogItem::class;

    protected static ?string $slug = 'help-types';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    protected static ?string $navigationParentItem = 'Nustatymai';

    protected static ?string $navigationLabel = 'Pagalbos tipai';

    protected static ?string $modelLabel = 'Pagalbos tipas';

    protected static ?string $pluralModelLabel = 'Pagalbos tipai';

    protected static ?string $breadcrumb = 'Pagalbos tipai';

    protected static ?int $navigationSort = 1;

    public static function catalog(): string
    {
        return CatalogItem::HELP_TYPE;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListHelpTypes::route('/'),
            'create' => CreateHelpType::route('/create'),
            'edit' => EditHelpType::route('/{record}/edit'),
        ];
    }
}
