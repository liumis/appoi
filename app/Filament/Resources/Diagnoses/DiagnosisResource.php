<?php

namespace App\Filament\Resources\Diagnoses;

use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Resources\Diagnoses\Pages\CreateDiagnosis;
use App\Filament\Resources\Diagnoses\Pages\EditDiagnosis;
use App\Filament\Resources\Diagnoses\Pages\ListDiagnoses;
use App\Models\Diagnosis;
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

class DiagnosisResource extends Resource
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

    protected static ?string $model = Diagnosis::class;

    protected static ?string $slug = 'diagnoses';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationLabel = 'TLK-10-AM';

    protected static ?string $modelLabel = 'Diagnozė';

    protected static ?string $pluralModelLabel = 'Diagnozės';

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    protected static ?string $navigationParentItem = 'Nustatymai';

    protected static ?int $navigationSort = 11;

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
                    ->maxLength(32),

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
            ->defaultSort('code')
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
            'index' => ListDiagnoses::route('/'),
            'create' => CreateDiagnosis::route('/create'),
            'edit' => EditDiagnosis::route('/{record}/edit'),
        ];
    }
}
