<?php

namespace App\Filament\Resources\DiagnosisVerifications;

use App\Filament\Resources\Concerns\InteractsWithCatalog;
use App\Filament\Resources\DiagnosisVerifications\Pages\CreateDiagnosisVerification;
use App\Filament\Resources\DiagnosisVerifications\Pages\EditDiagnosisVerification;
use App\Filament\Resources\DiagnosisVerifications\Pages\ListDiagnosisVerifications;
use App\Models\CatalogItem;
use BackedEnum;
use Filament\Resources\Resource;
use UnitEnum;

class DiagnosisVerificationResource extends Resource
{
    use InteractsWithCatalog;

    protected static ?string $model = CatalogItem::class;

    protected static ?string $slug = 'diagnosis-verifications';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    protected static ?string $navigationParentItem = 'Nustatymai';

    protected static ?string $navigationLabel = 'Diagnozės tikrumai';

    protected static ?string $modelLabel = 'Diagnozės tikrumas';

    protected static ?string $pluralModelLabel = 'Diagnozės tikrumai';

    protected static ?string $breadcrumb = 'Diagnozės tikrumai';

    protected static ?int $navigationSort = 7;

    public static function catalog(): string
    {
        return CatalogItem::DIAGNOSIS_VERIFICATION;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDiagnosisVerifications::route('/'),
            'create' => CreateDiagnosisVerification::route('/create'),
            'edit' => EditDiagnosisVerification::route('/{record}/edit'),
        ];
    }
}
