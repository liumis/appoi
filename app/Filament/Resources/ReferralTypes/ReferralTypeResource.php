<?php

namespace App\Filament\Resources\ReferralTypes;

use App\Filament\Resources\Concerns\InteractsWithCatalog;
use App\Filament\Resources\ReferralTypes\Pages\CreateReferralType;
use App\Filament\Resources\ReferralTypes\Pages\EditReferralType;
use App\Filament\Resources\ReferralTypes\Pages\ListReferralTypes;
use App\Models\CatalogItem;
use BackedEnum;
use Filament\Resources\Resource;
use UnitEnum;

class ReferralTypeResource extends Resource
{
    use InteractsWithCatalog;

    protected static ?string $model = CatalogItem::class;

    protected static ?string $slug = 'referral-types';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-paper-airplane';

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    protected static ?string $navigationParentItem = 'Nustatymai';

    protected static ?string $navigationLabel = 'Siuntimų tipai';

    protected static ?string $modelLabel = 'Siuntimo tipas';

    protected static ?string $pluralModelLabel = 'Siuntimų tipai';

    protected static ?string $breadcrumb = 'Siuntimų tipai';

    protected static ?int $navigationSort = 9;

    public static function catalog(): string
    {
        return CatalogItem::REFERRAL_TYPE;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReferralTypes::route('/'),
            'create' => CreateReferralType::route('/create'),
            'edit' => EditReferralType::route('/{record}/edit'),
        ];
    }
}
