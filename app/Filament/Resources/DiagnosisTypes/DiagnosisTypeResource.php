<?php

namespace App\Filament\Resources\DiagnosisTypes;

use App\Filament\Resources\Concerns\InteractsWithCatalog;
use App\Filament\Resources\DiagnosisTypes\Pages\CreateDiagnosisType;
use App\Filament\Resources\DiagnosisTypes\Pages\EditDiagnosisType;
use App\Filament\Resources\DiagnosisTypes\Pages\ListDiagnosisTypes;
use App\Models\CatalogItem;
use BackedEnum;
use Filament\Resources\Resource;
use UnitEnum;

class DiagnosisTypeResource extends Resource
{
    use InteractsWithCatalog;

    protected static ?string $model = CatalogItem::class;

    protected static ?string $slug = 'diagnosis-types';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    protected static ?string $navigationParentItem = 'Nustatymai';

    protected static ?string $navigationLabel = 'Diagnozės tipai';

    protected static ?string $modelLabel = 'Diagnozės tipas';

    protected static ?string $pluralModelLabel = 'Diagnozės tipai';

    protected static ?string $breadcrumb = 'Diagnozės tipai';

    protected static ?int $navigationSort = 5;

    public static function catalog(): string
    {
        return CatalogItem::DIAGNOSIS_TYPE;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDiagnosisTypes::route('/'),
            'create' => CreateDiagnosisType::route('/create'),
            'edit' => EditDiagnosisType::route('/{record}/edit'),
        ];
    }
}
