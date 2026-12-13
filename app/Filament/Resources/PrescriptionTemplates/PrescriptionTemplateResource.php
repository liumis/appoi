<?php

namespace App\Filament\Resources\PrescriptionTemplates;

use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Forms\DefaultTemplate;
use App\Filament\Forms\EspbiPrescription;
use App\Filament\Resources\PrescriptionTemplates\Pages\CreatePrescriptionTemplate;
use App\Filament\Resources\PrescriptionTemplates\Pages\EditPrescriptionTemplate;
use App\Filament\Resources\PrescriptionTemplates\Pages\ListPrescriptionTemplates;
use App\Filament\Tables\TemplateTable;
use App\Models\PrescriptionTemplate;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

class PrescriptionTemplateResource extends Resource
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

    protected static ?string $model = PrescriptionTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-beaker';

    protected static ?string $navigationLabel = 'Receptai';

    protected static ?string $modelLabel = 'Receptas';

    protected static ?string $pluralModelLabel = 'Receptai';

    protected static string|UnitEnum|null $navigationGroup = 'Šablonai';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'prescription-templates';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                self::text('name', 'Pavadinimas', true),

                DefaultTemplate::field(),

                Select::make('type')
                    ->label('Receptas (EREC01)')
                    ->options(fn (): array => EspbiPrescription::typeOptions())
                    ->searchable()
                    ->required()
                    ->native(false)
                    ->columnSpanFull(),
                self::text('substance', 'Veiklioji medžiaga'),
                self::text('strength', 'Stiprumas'),
                self::text('form', 'Farmacinė forma'),
                self::text('making', 'Gaminimo aprašymas'),
                self::text('dosage', 'Vartojimo nurodymas', true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(null)
            ->columns([
                TemplateTable::name('name', [
                    'type',
                    'dosage',
                ], [
                    'type' => 'Receptas (EREC01)',
                    'substance' => 'Veiklioji medžiaga',
                    'strength' => 'Stiprumas',
                    'form' => 'Farmacinė forma',
                    'making' => 'Gaminimo aprašymas',
                    'dosage' => 'Vartojimo nurodymas',
                ], [
                    'type' => EspbiPrescription::typeOptions(),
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
            'index' => ListPrescriptionTemplates::route('/'),
            'create' => CreatePrescriptionTemplate::route('/create'),
            'edit' => EditPrescriptionTemplate::route('/{record}/edit'),
        ];
    }

    private static function text(string $name, string $label, bool $required = false): Textarea
    {
        return Textarea::make($name)
            ->label($label)
            ->required($required)
            ->rows(3)
            ->maxLength(400)
            ->columnSpanFull();
    }
}
