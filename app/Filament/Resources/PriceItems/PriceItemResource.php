<?php

namespace App\Filament\Resources\PriceItems;

use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Resources\PriceItems\Pages\CreatePriceItem;
use App\Filament\Resources\PriceItems\Pages\EditPriceItem;
use App\Filament\Resources\PriceItems\Pages\ListPriceItems;
use App\Models\PriceItem;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;

class PriceItemResource extends Resource
{
    use AuthorizesArea;

    protected static function accessArea(): string
    {
        return 'prices';
    }

    protected static ?string $model = PriceItem::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Kainynas';

    protected static ?string $modelLabel = 'Kaina';

    protected static ?string $pluralModelLabel = 'Kainynas';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'prices';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('category')
                    ->label('Kategorija')
                    ->required()
                    ->maxLength(255)
                    ->datalist(fn (): array => PriceItem::query()->orderBy('position')->pluck('category')->unique()->values()->all())
                    ->columnSpanFull(),

                TextInput::make('name')
                    ->label('Pavadinimas')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),

                TextInput::make('price_from')
                    ->label('Kaina nuo')
                    ->numeric()
                    ->required()
                    ->minValue(0)
                    ->step(0.01)
                    ->suffix('€'),

                TextInput::make('price_to')
                    ->label('Kaina iki')
                    ->numeric()
                    ->required()
                    ->minValue(0)
                    ->step(0.01)
                    ->suffix('€')
                    ->gte('price_from')
                    ->validationMessages([
                        'gte' => 'Kaina iki negali būti mažesnė už kainą nuo.',
                    ]),

                TextInput::make('default_price')
                    ->label('Numatytoji kaina')
                    ->helperText('Naudojama dažniausiai. Turi patekti į rėžius.')
                    ->numeric()
                    ->required()
                    ->minValue(0)
                    ->step(0.01)
                    ->suffix('€')
                    ->gte('price_from')
                    ->lte('price_to')
                    ->validationMessages([
                        'gte' => 'Numatytoji kaina turi patekti į rėžius.',
                        'lte' => 'Numatytoji kaina turi patekti į rėžius.',
                    ])
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('category')
                    ->label('Kategorija')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->view('filament.tables.columns.double-click')
                    ->viewData([
                        'editor' => 'text',
                        'method' => 'savePriceCell',
                    ])
                    ->disabledClick(),

                TextColumn::make('name')
                    ->label('Pavadinimas')
                    ->searchable()
                    ->sortable()
                    ->view('filament.tables.columns.double-click')
                    ->viewData([
                        'editor' => 'text',
                        'method' => 'savePriceCell',
                    ])
                    ->disabledClick(),

                TextColumn::make('price_from')
                    ->label('Rėžiai')
                    ->width('13rem')
                    ->view('filament.tables.columns.double-click')
                    ->viewData([
                        'editor' => 'range',
                        'method' => 'savePriceRange',
                    ])
                    ->disabledClick(),

                TextColumn::make('default_price')
                    ->label('Numatytoji')
                    ->width('7.5rem')
                    ->sortable()
                    ->view('filament.tables.columns.double-click')
                    ->viewData([
                        'editor' => 'money',
                        'method' => 'savePriceCell',
                        'bold' => true,
                    ])
                    ->disabledClick(),
            ])
            ->recordUrl(null)
            ->filters([
                SelectFilter::make('category')
                    ->label('Kategorija')
                    ->options(fn (): array => PriceItem::query()
                        ->orderBy('position')
                        ->pluck('category')
                        ->unique()
                        ->mapWithKeys(fn (string $category): array => [$category => $category])
                        ->all()),
            ])
            ->groups([
                Group::make('category_position')
                    ->label('Kategorija')
                    ->getTitleFromRecordUsing(fn (PriceItem $record): string => (string) $record->category)
                    ->collapsible(),
            ])
            ->defaultGroup('category_position')
            ->defaultSort('position')
            ->paginated(false)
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

    public static function money(mixed $amount): string
    {
        return number_format((float) $amount, 2, ',', ' ').' €';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPriceItems::route('/'),
            'create' => CreatePriceItem::route('/create'),
            'edit' => EditPriceItem::route('/{record}/edit'),
        ];
    }
}
