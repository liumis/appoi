<?php

namespace App\Filament\Resources\ArrivalTemplates;

use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Forms\DefaultTemplate;
use App\Filament\Forms\EspbiArrival;
use App\Filament\Resources\ArrivalTemplates\Pages\CreateArrivalTemplate;
use App\Filament\Resources\ArrivalTemplates\Pages\EditArrivalTemplate;
use App\Filament\Resources\ArrivalTemplates\Pages\ListArrivalTemplates;
use App\Filament\Tables\TemplateTable;
use App\Models\ArrivalTemplate;
use App\Models\CatalogItem;
use App\Services\Espbi\ArrivalService;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

class ArrivalTemplateResource extends Resource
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

    protected static ?string $model = ArrivalTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-right-circle';

    protected static ?string $navigationLabel = 'Atvykimai';

    protected static ?string $modelLabel = 'Atvykimas';

    protected static ?string $pluralModelLabel = 'Atvykimai';

    protected static string|UnitEnum|null $navigationGroup = 'Šablonai';

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'arrival-templates';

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

                ...collect(self::fields())
                    ->map(fn (string $label, string $field): Select => Select::make($field)
                        ->label($label)
                        ->options(fn (): array => self::fieldOptions($field))
                        ->default(self::fieldDefault($field))
                        ->placeholder(self::isRequired($field) ? null : 'Nenurodytas')
                        ->required(self::isRequired($field))
                        ->native(false)
                        ->columnSpanFull())
                    ->values()
                    ->all(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(null)
            ->columns([
                TemplateTable::name('name', [
                    'help_type',
                    'event_class',
                ], self::fields(), [
                    'help_type' => self::fieldOptions('help_type'),
                    'event_class' => self::fieldOptions('event_class'),
                    'encounter_type' => self::fieldOptions('encounter_type'),
                    'service_reason' => self::fieldOptions('service_reason'),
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
            'index' => ListArrivalTemplates::route('/'),
            'create' => CreateArrivalTemplate::route('/create'),
            'edit' => EditArrivalTemplate::route('/{record}/edit'),
        ];
    }

    public static function isRequired(string $field): bool
    {
        return in_array($field, ['help_type', 'event_class'], true);
    }

    public static function fieldDefault(string $field): ?string
    {
        return match ($field) {
            'help_type' => ArrivalService::DENTAL_HELP_TYPE,
            'event_class' => ArrivalService::DENTAL_EVENT_CLASS,
            default => null,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function fields(): array
    {
        return [
            'help_type' => 'Pagalbos tipas',
            'event_class' => 'Atvykimo įvykis',
            'encounter_type' => 'Atvykimo tipas',
            'service_reason' => 'Aptarnavimo būdas',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function fieldOptions(string $field): array
    {
        return match ($field) {
            'help_type' => EspbiArrival::options(CatalogItem::HELP_TYPE, ArrivalService::HELP_TYPES),
            'event_class' => EspbiArrival::options(CatalogItem::ARRIVAL_EVENT, ArrivalService::EVENT_CLASSES),
            'encounter_type' => EspbiArrival::options(CatalogItem::ARRIVAL_TYPE, ArrivalService::ENCOUNTER_TYPES),
            'service_reason' => EspbiArrival::options(CatalogItem::SERVICE_METHOD, ArrivalService::SERVICE_REASONS),
            default => [],
        };
    }
}
