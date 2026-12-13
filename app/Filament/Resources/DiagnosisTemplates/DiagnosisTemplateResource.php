<?php

namespace App\Filament\Resources\DiagnosisTemplates;

use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Forms\DefaultTemplate;
use App\Filament\Forms\EspbiDiagnosis;
use App\Filament\Resources\DiagnosisTemplates\Pages\CreateDiagnosisTemplate;
use App\Filament\Resources\DiagnosisTemplates\Pages\EditDiagnosisTemplate;
use App\Filament\Resources\DiagnosisTemplates\Pages\ListDiagnosisTemplates;
use App\Filament\Tables\TemplateTable;
use App\Models\CatalogItem;
use App\Models\DiagnosisTemplate;
use App\Services\Espbi\EspbiCatalog;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

class DiagnosisTemplateResource extends Resource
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

    protected static ?string $model = DiagnosisTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationLabel = 'Diagnozės';

    protected static ?string $modelLabel = 'Diagnozė';

    protected static ?string $pluralModelLabel = 'Diagnozės';

    protected static string|UnitEnum|null $navigationGroup = 'Šablonai';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'diagnosis-templates';

    public static function form(Schema $schema): Schema
    {
        $catalog = app(EspbiCatalog::class);

        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')
                    ->label('Pavadinimas')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),

                DefaultTemplate::field(),

                Select::make('code')
                    ->label('TLK-10-AM')
                    ->options(fn (): array => EspbiDiagnosis::codeOptions())
                    ->searchable()
                    ->required()
                    ->native(false),

                Select::make('type')
                    ->label('Tipas')
                    ->options(fn (): array => EspbiDiagnosis::catalogOptions(CatalogItem::DIAGNOSIS_TYPE, $catalog->diagnosisTypes()))
                    ->required()
                    ->native(false),

                Select::make('status')
                    ->label('Būsena')
                    ->options(fn (): array => EspbiDiagnosis::catalogOptions(CatalogItem::DIAGNOSIS_STATUS, $catalog->clinicalStatuses()))
                    ->live()
                    ->required()
                    ->native(false),

                Select::make('verification')
                    ->label('Tikrumas')
                    ->options(fn (): array => EspbiDiagnosis::catalogOptions(CatalogItem::DIAGNOSIS_VERIFICATION, $catalog->verificationStatuses()))
                    ->required()
                    ->native(false),

                Select::make('severity')
                    ->label('Sunkumas')
                    ->options(fn (): array => EspbiDiagnosis::catalogOptions(CatalogItem::DIAGNOSIS_SEVERITY, $catalog->severities()))
                    ->placeholder('Nenurodytas')
                    ->native(false)
                    ->columnSpanFull(),

                Textarea::make('notes')
                    ->label('Detalus aprašymas')
                    ->rows(3)
                    ->maxLength(400)
                    ->columnSpanFull(),

                Textarea::make('circumstances')
                    ->label('Sprendimo aplinkybės')
                    ->rows(3)
                    ->maxLength(400)
                    ->required(fn (Get $get): bool => in_array((string) $get('status'), $catalog->closedStatuses(), true))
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

                Textarea::make('recommendations')
                    ->label('Rekomendacijos')
                    ->required()
                    ->rows(3)
                    ->maxLength(400)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        $catalog = app(EspbiCatalog::class);

        return $table
            ->recordUrl(null)
            ->columns([
                TemplateTable::name('name', [
                    'code',
                    'type',
                    'status',
                    'complaint',
                    'objective',
                    'treatment',
                ], [
                    'code' => 'TLK-10-AM',
                    'type' => 'Tipas',
                    'status' => 'Būsena',
                    'verification' => 'Tikrumas',
                    'severity' => 'Sunkumas',
                    'notes' => 'Detalus aprašymas',
                    'circumstances' => 'Sprendimo aplinkybės',
                    'complaint' => 'Nusiskundimai',
                    'anamnesis' => 'Anamnezė',
                    'objective' => 'Būklės įvertinimas',
                    'treatment' => 'Taikytas gydymas',
                    'recommendations' => 'Rekomendacijos',
                ], [
                    'code' => EspbiDiagnosis::codeOptions(),
                    'type' => EspbiDiagnosis::catalogOptions(CatalogItem::DIAGNOSIS_TYPE, $catalog->diagnosisTypes()),
                    'status' => EspbiDiagnosis::catalogOptions(CatalogItem::DIAGNOSIS_STATUS, $catalog->clinicalStatuses()),
                    'verification' => EspbiDiagnosis::catalogOptions(CatalogItem::DIAGNOSIS_VERIFICATION, $catalog->verificationStatuses()),
                    'severity' => EspbiDiagnosis::catalogOptions(CatalogItem::DIAGNOSIS_SEVERITY, $catalog->severities()),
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
            'index' => ListDiagnosisTemplates::route('/'),
            'create' => CreateDiagnosisTemplate::route('/create'),
            'edit' => EditDiagnosisTemplate::route('/{record}/edit'),
        ];
    }
}
