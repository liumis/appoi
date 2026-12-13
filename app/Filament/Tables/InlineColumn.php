<?php

namespace App\Filament\Tables;

use Filament\Tables\Columns\TextColumn;

class InlineColumn
{
    /**
     * @param  array<string, string>  $options
     */
    public static function make(string $name, string $editor, array $options = []): TextColumn
    {
        return TextColumn::make($name)
            ->view('filament.tables.columns.double-click')
            ->viewData([
                'editor' => $editor,
                'method' => 'saveTemplateCell',
                'options' => $options,
            ])
            ->disabledClick();
    }
}
