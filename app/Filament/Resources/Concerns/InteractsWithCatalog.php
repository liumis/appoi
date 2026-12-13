<?php

namespace App\Filament\Resources\Concerns;

use App\Models\CompanySetting;
use App\Support\PanelAccess;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

trait InteractsWithCatalog
{
    abstract public static function catalog(): string;

    public static function canAccess(): bool
    {
        return CompanySetting::espbiEnabled()
            && PanelAccess::allows(PanelAccess::user(), 'settings');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->label('Kodas')
                    ->readOnly()
                    ->maxLength(64),

                TextInput::make('name')
                    ->label('Pavadinimas')
                    ->required()
                    ->maxLength(2000)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Kodas')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('name')
                    ->label('Pavadinimas')
                    ->searchable()
                    ->wrap()
                    ->view('filament.tables.columns.double-click')
                    ->viewData([
                        'editor' => 'text',
                        'method' => 'saveEsveikataName',
                    ])
                    ->disabledClick(),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('catalog', static::catalog());
    }
}
