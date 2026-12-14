<?php

namespace App\Filament\Resources\Notes;

use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Resources\Notes\Pages\CreateNote;
use App\Filament\Resources\Notes\Pages\EditNote;
use App\Filament\Resources\Notes\Pages\ListNotes;
use App\Models\Note;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class NoteResource extends Resource
{
    use AuthorizesArea;

    protected static function accessArea(): string
    {
        return 'clinic';
    }

    protected static ?string $model = Note::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-pencil-square';

    protected static ?string $navigationLabel = 'Užrašai';

    protected static ?string $modelLabel = 'Užrašas';

    protected static ?string $pluralModelLabel = 'Užrašai';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $format = fn (int $count): string => number_format($count, 0, ',', ' ');

        return $format(Note::query()->whereDate('date', '>=', today())->count())
            .'/'.$format(Note::query()->count());
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'gray';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Būsimi / visi';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('date')
                    ->label('Data')
                    ->required()
                    ->native(false)
                    ->displayFormat('Y-m-d'),

                TextInput::make('name')
                    ->label('Vardas')
                    ->required()
                    ->maxLength(255),

                TextInput::make('surname')
                    ->label('Pavardė')
                    ->maxLength(255),

                TextInput::make('phone')
                    ->label('Telefonas')
                    ->tel()
                    ->maxLength(60),

                Textarea::make('message')
                    ->label('Komentaras')
                    ->required()
                    ->rows(4)
                    ->maxLength(5000)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('date')
                    ->label('Data')
                    ->date('Y-m-d')
                    ->sortable(),

                TextColumn::make('name')
                    ->label('Vardas')
                    ->state(fn (Note $record): string => $record->name ?: ($record->user?->name ?: '—'))
                    ->searchable(),

                TextColumn::make('surname')
                    ->label('Pavardė')
                    ->state(fn (Note $record): string => filled($record->name)
                        ? ($record->surname ?: '—')
                        : ($record->user?->surname ?: '—'))
                    ->searchable(),

                TextColumn::make('phone')
                    ->label('Telefonas')
                    ->placeholder('—')
                    ->searchable(),

                TextColumn::make('message')
                    ->label('Komentaras')
                    ->wrap()
                    ->searchable(),
            ])
            ->defaultSort('date', 'desc')
            ->recordClasses(fn (Note $record): ?string => $record->date?->lt(today()) ? 'note-row-past' : null)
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
            'index' => ListNotes::route('/'),
            'create' => CreateNote::route('/create'),
            'edit' => EditNote::route('/{record}/edit'),
        ];
    }
}
