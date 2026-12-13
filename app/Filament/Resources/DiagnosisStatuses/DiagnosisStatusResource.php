<?php

namespace App\Filament\Resources\DiagnosisStatuses;

use App\Filament\Resources\Concerns\InteractsWithCatalog;
use App\Filament\Resources\DiagnosisStatuses\Pages\CreateDiagnosisStatus;
use App\Filament\Resources\DiagnosisStatuses\Pages\EditDiagnosisStatus;
use App\Filament\Resources\DiagnosisStatuses\Pages\ListDiagnosisStatuses;
use App\Models\CatalogItem;
use BackedEnum;
use Filament\Resources\Resource;
use UnitEnum;

class DiagnosisStatusResource extends Resource
{
    use InteractsWithCatalog;

    protected static ?string $model = CatalogItem::class;

    protected static ?string $slug = 'diagnosis-statuses';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-check-circle';

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    protected static ?string $navigationParentItem = 'Nustatymai';

    protected static ?string $navigationLabel = 'Diagnozės būsenos';

    protected static ?string $modelLabel = 'Diagnozės būsena';

    protected static ?string $pluralModelLabel = 'Diagnozės būsenos';

    protected static ?string $breadcrumb = 'Diagnozės būsenos';

    protected static ?int $navigationSort = 6;

    public static function catalog(): string
    {
        return CatalogItem::DIAGNOSIS_STATUS;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDiagnosisStatuses::route('/'),
            'create' => CreateDiagnosisStatus::route('/create'),
            'edit' => EditDiagnosisStatus::route('/{record}/edit'),
        ];
    }
}
