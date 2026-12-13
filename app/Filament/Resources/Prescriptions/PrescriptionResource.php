<?php

namespace App\Filament\Resources\Prescriptions;

use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Resources\Prescriptions\Pages\CreatePrescription;
use App\Filament\Resources\Prescriptions\Pages\EditPrescription;
use App\Filament\Resources\Prescriptions\Pages\ListPrescriptions;
use App\Models\Prescription;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class PrescriptionResource extends Resource
{
    use AuthorizesArea;

    protected static function accessArea(): string
    {
        return 'settings';
    }

    protected static function requiresEspbi(): bool
    {
        return true;
    }

    protected static ?string $model = Prescription::class;

    protected static ?string $slug = 'prescriptions';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-archive-box';

    protected static ?string $navigationLabel = 'Vaistų registras';

    protected static ?string $modelLabel = 'Vaistas';

    protected static ?string $pluralModelLabel = 'Vaistai';

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    protected static ?string $navigationParentItem = 'Nustatymai';

    protected static ?int $navigationSort = 12;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('external_id')
                    ->label('ID')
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
                TextColumn::make('external_id')
                    ->label('ID')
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

    public static function getPages(): array
    {
        return [
            'index' => ListPrescriptions::route('/'),
            'create' => CreatePrescription::route('/create'),
            'edit' => EditPrescription::route('/{record}/edit'),
        ];
    }
}
