<?php

namespace App\Filament\Resources\PrescriptionTypes;

use App\Filament\Resources\Concerns\InteractsWithCatalog;
use App\Filament\Resources\PrescriptionTypes\Pages\CreatePrescriptionType;
use App\Filament\Resources\PrescriptionTypes\Pages\EditPrescriptionType;
use App\Filament\Resources\PrescriptionTypes\Pages\ListPrescriptionTypes;
use App\Models\CatalogItem;
use BackedEnum;
use Filament\Resources\Resource;
use UnitEnum;

class PrescriptionTypeResource extends Resource
{
    use InteractsWithCatalog;

    protected static ?string $model = CatalogItem::class;

    protected static ?string $slug = 'prescription-types';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    protected static ?string $navigationParentItem = 'Nustatymai';

    protected static ?string $navigationLabel = 'Receptų tipai';

    protected static ?string $modelLabel = 'Recepto tipas';

    protected static ?string $pluralModelLabel = 'Receptų tipai';

    protected static ?string $breadcrumb = 'Receptų tipai';

    protected static ?int $navigationSort = 10;

    public static function catalog(): string
    {
        return CatalogItem::PRESCRIPTION_TYPE;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPrescriptionTypes::route('/'),
            'create' => CreatePrescriptionType::route('/create'),
            'edit' => EditPrescriptionType::route('/{record}/edit'),
        ];
    }
}
