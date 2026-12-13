<?php

namespace App\Filament\Resources\SmsMessages;

use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Resources\SmsMessages\Pages\ListSmsMessages;
use App\Models\SmsMessage;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class SmsMessageResource extends Resource
{
    use AuthorizesArea;

    protected static function accessArea(): string
    {
        return 'system';
    }

    protected static ?string $model = SmsMessage::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static ?string $navigationLabel = 'SMS žurnalas';

    protected static ?string $modelLabel = 'SMS žinutė';

    protected static ?string $pluralModelLabel = 'SMS žurnalas';

    protected static string|UnitEnum|null $navigationGroup = 'SMS';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sent_at')
                    ->label('Išsiųsta')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),

                TextColumn::make('visit.customer.name')
                    ->label('Pacientas')
                    ->state(fn (SmsMessage $record): string => $record->visit?->customer?->displayName() ?: '—')
                    ->searchable(query: function (Builder $query, string $search): void {
                        $query->whereHas('visit.customer', function (Builder $customer) use ($search): void {
                            $customer->where(function (Builder $customer) use ($search): void {
                                $customer->where('name', 'like', "%{$search}%")
                                    ->orWhere('surname', 'like', "%{$search}%");
                            });
                        });
                    }),

                TextColumn::make('phone')
                    ->label('Telefonas')
                    ->searchable(),

                TextColumn::make('body')
                    ->label('Tekstas')
                    ->wrap()
                    ->limit(80),

                TextColumn::make('reply')
                    ->label('Atsakymas')
                    ->placeholder('—'),

                TextColumn::make('device')
                    ->label('Įrenginys')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('sent_at', 'desc')
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSmsMessages::route('/'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['visit.customer']);
    }
}
