<?php

namespace App\Filament\Resources\ReferralTemplates;

use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Forms\DefaultTemplate;
use App\Filament\Forms\EspbiReferral;
use App\Filament\Resources\ReferralTemplates\Pages\CreateReferralTemplate;
use App\Filament\Resources\ReferralTemplates\Pages\EditReferralTemplate;
use App\Filament\Resources\ReferralTemplates\Pages\ListReferralTemplates;
use App\Filament\Tables\TemplateTable;
use App\Models\ReferralTemplate;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

class ReferralTemplateResource extends Resource
{
    use AuthorizesArea;

    protected static function accessArea(): string
    {
        return 'clinic';
    }

    protected static function requiresEspbi(): bool
    {
        return true;
    }

    protected static ?string $model = ReferralTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?string $navigationLabel = 'Siuntimai';

    protected static ?string $modelLabel = 'Siuntimas';

    protected static ?string $pluralModelLabel = 'Siuntimai';

    protected static string|UnitEnum|null $navigationGroup = 'Šablonai';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'referral-templates';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Pavadinimas')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),

                DefaultTemplate::field(),

                Select::make('type')
                    ->label('Siuntimas (E027)')
                    ->options(fn (): array => EspbiReferral::typeOptions())
                    ->searchable()
                    ->required()
                    ->native(false)
                    ->columnSpanFull(),

                Textarea::make('note')
                    ->label('Papildomas aprašymas specialistui')
                    ->required()
                    ->rows(3)
                    ->maxLength(400)
                    ->columnSpanFull(),

                Textarea::make('complaint')
                    ->label('Nusiskundimai')
                    ->required()
                    ->rows(3)
                    ->maxLength(400)
                    ->columnSpanFull(),

                Textarea::make('anamnesis')
                    ->label('Anamnezė')
                    ->required()
                    ->rows(3)
                    ->maxLength(400)
                    ->columnSpanFull(),

                Textarea::make('objective')
                    ->label('Būklės įvertinimas')
                    ->required()
                    ->rows(3)
                    ->maxLength(400)
                    ->columnSpanFull(),

                Textarea::make('treatment')
                    ->label('Taikytas gydymas')
                    ->required()
                    ->rows(3)
                    ->maxLength(400)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(null)
            ->columns([
                TemplateTable::name('name', [
                    'type',
                    'note',
                    'complaint',
                    'anamnesis',
                    'objective',
                    'treatment',
                ], [
                    'type' => 'Siuntimas (E027)',
                    'note' => 'Papildomas aprašymas specialistui',
                    'complaint' => 'Nusiskundimai',
                    'anamnesis' => 'Anamnezė',
                    'objective' => 'Būklės įvertinimas',
                    'treatment' => 'Taikytas gydymas',
                ], [
                    'type' => EspbiReferral::typeOptions(),
                ]),

                DefaultTemplate::column(),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make(),
                TemplateTable::deleteAction(),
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
            'index' => ListReferralTemplates::route('/'),
            'create' => CreateReferralTemplate::route('/create'),
            'edit' => EditReferralTemplate::route('/{record}/edit'),
        ];
    }
}
