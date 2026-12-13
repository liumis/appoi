<?php

namespace App\Filament\Resources\SmsTemplates;

use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Resources\SmsTemplates\Pages\CreateSmsTemplate;
use App\Filament\Resources\SmsTemplates\Pages\EditSmsTemplate;
use App\Filament\Resources\SmsTemplates\Pages\ListSmsTemplates;
use App\Models\SmsTemplate;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

class SmsTemplateResource extends Resource
{
    use AuthorizesArea;

    protected static function accessArea(): string
    {
        return 'system';
    }

    protected static ?string $model = SmsTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationLabel = 'SMS šablonai';

    protected static ?string $modelLabel = 'SMS šablonas';

    protected static ?string $pluralModelLabel = 'SMS šablonai';

    protected static string|UnitEnum|null $navigationGroup = 'SMS';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Pavadinimas')
                    ->required()
                    ->maxLength(255),

                Textarea::make('body')
                    ->label('Tekstas')
                    ->required()
                    ->rows(5)
                    ->maxLength(1000)
                    ->helperText('<%p%> pacientas, <%d%> vizito laikas, <%pa%> vizito tipas, <%g%> gydytojas.')
                    ->columnSpanFull(),

                Toggle::make('is_reminder')
                    ->label('Naudojamas priminimams')
                    ->helperText('Gali būti tik vienas. Rytinis siuntimas naudoja šį šabloną.')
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

                TextColumn::make('body')
                    ->label('Tekstas')
                    ->wrap()
                    ->limit(80)
                    ->searchable(),

                ToggleColumn::make('is_reminder')
                    ->label('Priminimas'),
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
            'index' => ListSmsTemplates::route('/'),
            'create' => CreateSmsTemplate::route('/create'),
            'edit' => EditSmsTemplate::route('/{record}/edit'),
        ];
    }
}
