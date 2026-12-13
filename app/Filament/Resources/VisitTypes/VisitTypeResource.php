<?php

namespace App\Filament\Resources\VisitTypes;

use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Resources\VisitTypes\Pages\CreateVisitType;
use App\Filament\Resources\VisitTypes\Pages\EditVisitType;
use App\Filament\Resources\VisitTypes\Pages\ListVisitTypes;
use App\Models\VisitType;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class VisitTypeResource extends Resource
{
    use AuthorizesArea;

    protected static function accessArea(): string
    {
        return 'clinic';
    }

    protected static ?string $model = VisitType::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-swatch';

    protected static ?string $navigationLabel = 'Vizitų tipai';

    protected static ?string $modelLabel = 'Vizito tipas';

    protected static ?string $pluralModelLabel = 'Vizitų tipai';

    protected static string|UnitEnum|null $navigationGroup = 'Vizitai';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Pavadinimas')
                    ->required()
                    ->maxLength(255),

                ColorPicker::make('color')
                    ->label('Spalva')
                    ->hex()
                    ->default('#3a87ad'),

                TextInput::make('default_time')
                    ->label('Trukmė (min.)')
                    ->numeric()
                    ->required()
                    ->minValue(1)
                    ->maxValue(1440)
                    ->default(30)
                    ->suffix('min.'),

                Toggle::make('non_functional')
                    ->label('Nefunkcinis')
                    ->helperText('Atostogos, pietūs, kursai ir panašūs įrašai. Statistikoje nerodomi, kol neįjungta atitinkama varnelė.')
                    ->default(false),

                Toggle::make('sms_enabled')
                    ->label('SMS priminimas')
                    ->default(true),

                Select::make('sms_device_id')
                    ->label('SMS įrenginys')
                    ->relationship('smsDevice', 'name')
                    ->placeholder('Numatytasis')
                    ->native(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(null)
            ->columns([
                static::doubleClickColumn('name', 'text')
                    ->label('Pavadinimas')
                    ->searchable()
                    ->sortable(),

                static::doubleClickColumn('color', 'color')
                    ->label('Spalva'),

                static::doubleClickColumn('default_time', 'number', ' min.')
                    ->label('Trukmė')
                    ->sortable(),

                static::doubleClickColumn('non_functional', 'boolean')
                    ->label('Nefunkcinis'),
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

    protected static function doubleClickColumn(string $name, string $editor, string $suffix = ''): TextColumn
    {
        return TextColumn::make($name)
            ->view('filament.tables.columns.double-click')
            ->viewData([
                'editor' => $editor,
                'method' => 'saveVisitTypeCell',
                'suffix' => $suffix,
            ])
            ->disabledClick();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVisitTypes::route('/'),
            'create' => CreateVisitType::route('/create'),
            'edit' => EditVisitType::route('/{record}/edit'),
        ];
    }
}
