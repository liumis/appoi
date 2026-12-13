<?php

namespace App\Filament\Resources\ServiceMethods;

use App\Filament\Resources\Concerns\InteractsWithCatalog;
use App\Filament\Resources\ServiceMethods\Pages\CreateServiceMethod;
use App\Filament\Resources\ServiceMethods\Pages\EditServiceMethod;
use App\Filament\Resources\ServiceMethods\Pages\ListServiceMethods;
use App\Models\CatalogItem;
use BackedEnum;
use Filament\Resources\Resource;
use UnitEnum;

class ServiceMethodResource extends Resource
{
    use InteractsWithCatalog;

    protected static ?string $model = CatalogItem::class;

    protected static ?string $slug = 'service-methods';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    protected static ?string $navigationParentItem = 'Nustatymai';

    protected static ?string $navigationLabel = 'Aptarnavimo būdai';

    protected static ?string $modelLabel = 'Aptarnavimo būdas';

    protected static ?string $pluralModelLabel = 'Aptarnavimo būdai';

    protected static ?string $breadcrumb = 'Aptarnavimo būdai';

    protected static ?int $navigationSort = 4;

    public static function catalog(): string
    {
        return CatalogItem::SERVICE_METHOD;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServiceMethods::route('/'),
            'create' => CreateServiceMethod::route('/create'),
            'edit' => EditServiceMethod::route('/{record}/edit'),
        ];
    }
}
