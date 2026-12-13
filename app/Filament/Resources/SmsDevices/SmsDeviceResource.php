<?php

namespace App\Filament\Resources\SmsDevices;

use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Resources\SmsDevices\Pages\CreateSmsDevice;
use App\Filament\Resources\SmsDevices\Pages\EditSmsDevice;
use App\Filament\Resources\SmsDevices\Pages\ListSmsDevices;
use App\Models\SmsDevice;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

class SmsDeviceResource extends Resource
{
    use AuthorizesArea;

    protected static function accessArea(): string
    {
        return 'system';
    }

    protected static ?string $model = SmsDevice::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-device-phone-mobile';

    protected static ?string $navigationLabel = 'SMS įrenginiai';

    protected static ?string $modelLabel = 'SMS įrenginys';

    protected static ?string $pluralModelLabel = 'SMS įrenginiai';

    protected static string|UnitEnum|null $navigationGroup = 'SMS';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Pavadinimas')
                    ->required()
                    ->maxLength(255),

                TextInput::make('device_id')
                    ->label('Įrenginio ID')
                    ->required()
                    ->maxLength(255)
                    ->helperText('Vartų įrenginio numeris, ne prisijungimo raktas.'),

                Select::make('sim')
                    ->label('SIM kortelė')
                    ->options([
                        1 => '1',
                        2 => '2',
                    ])
                    ->placeholder('Numatytoji')
                    ->native(false),

                Toggle::make('is_default')
                    ->label('Numatytasis')
                    ->helperText('Naudojamas, kai vizito tipas neturi savo įrenginio. Gali būti tik vienas.')
                    ->default(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Pavadinimas')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('device_id')
                    ->label('Įrenginio ID')
                    ->searchable(),

                TextColumn::make('sim')
                    ->label('SIM')
                    ->placeholder('Numatytoji'),

                ToggleColumn::make('is_default')
                    ->label('Numatytasis'),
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

    public static function getPages(): array
    {
        return [
            'index' => ListSmsDevices::route('/'),
            'create' => CreateSmsDevice::route('/create'),
            'edit' => EditSmsDevice::route('/{record}/edit'),
        ];
    }
}
