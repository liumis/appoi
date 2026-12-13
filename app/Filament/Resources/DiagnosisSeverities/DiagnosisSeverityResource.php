<?php

namespace App\Filament\Resources\DiagnosisSeverities;

use App\Filament\Resources\Concerns\InteractsWithCatalog;
use App\Filament\Resources\DiagnosisSeverities\Pages\CreateDiagnosisSeverity;
use App\Filament\Resources\DiagnosisSeverities\Pages\EditDiagnosisSeverity;
use App\Filament\Resources\DiagnosisSeverities\Pages\ListDiagnosisSeverities;
use App\Models\CatalogItem;
use BackedEnum;
use Filament\Resources\Resource;
use UnitEnum;

class DiagnosisSeverityResource extends Resource
{
    use InteractsWithCatalog;

    protected static ?string $model = CatalogItem::class;

    protected static ?string $slug = 'diagnosis-severities';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    protected static ?string $navigationParentItem = 'Nustatymai';

    protected static ?string $navigationLabel = 'Diagnozės sunkumai';

    protected static ?string $modelLabel = 'Diagnozės sunkumas';

    protected static ?string $pluralModelLabel = 'Diagnozės sunkumai';

    protected static ?string $breadcrumb = 'Diagnozės sunkumai';

    protected static ?int $navigationSort = 8;

    public static function catalog(): string
    {
        return CatalogItem::DIAGNOSIS_SEVERITY;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDiagnosisSeverities::route('/'),
            'create' => CreateDiagnosisSeverity::route('/create'),
            'edit' => EditDiagnosisSeverity::route('/{record}/edit'),
        ];
    }
}
