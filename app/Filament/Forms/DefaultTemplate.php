<?php

namespace App\Filament\Forms;

use Filament\Forms\Components\Toggle;
use Filament\Tables\Columns\ToggleColumn;

class DefaultTemplate
{
    public static function field(): Toggle
    {
        return Toggle::make('is_default')
            ->label('Numatytasis')
            ->helperText('Gali būti tik vienas. Atidarius tuščią formą, šio šablono duomenys užkraunami automatiškai.')
            ->default(false)
            ->columnSpanFull();
    }

    public static function column(): ToggleColumn
    {
        return ToggleColumn::make('is_default')
            ->label('Numatytasis');
    }
}
