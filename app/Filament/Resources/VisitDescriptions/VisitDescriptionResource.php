<?php

namespace App\Filament\Resources\VisitDescriptions;

use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Forms\DefaultTemplate;
use App\Filament\Resources\VisitDescriptions\Pages\CreateVisitDescription;
use App\Filament\Resources\VisitDescriptions\Pages\EditVisitDescription;
use App\Filament\Resources\VisitDescriptions\Pages\ListVisitDescriptions;
use App\Filament\Tables\TemplateTable;
use App\Models\VisitDescription;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

class VisitDescriptionResource extends Resource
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

    protected static ?string $model = VisitDescription::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Vizito aprašymai';

    protected static ?string $modelLabel = 'Vizito aprašymas';

    protected static ?string $pluralModelLabel = 'Vizito aprašymai';

    protected static string|UnitEnum|null $navigationGroup = 'Šablonai';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'visit-descriptions';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')
                    ->label('Pavadinimas')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),

                DefaultTemplate::field(),

                ...collect(VisitDescription::FIELDS)
                    ->map(fn (string $label, string $field): Textarea => Textarea::make($field)
                        ->label($label)
                        ->markAsRequired(in_array($field, VisitDescription::REQUIRED_ON_DOCUMENT, true))
                        ->rows(3)
                        ->maxLength(400))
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
                    'complaint',
                    'treatment',
                    'recommendations',
                ], VisitDescription::FIELDS),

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
            'index' => ListVisitDescriptions::route('/'),
            'create' => CreateVisitDescription::route('/create'),
            'edit' => EditVisitDescription::route('/{record}/edit'),
        ];
    }
}
