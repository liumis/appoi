<?php

namespace App\Filament\Resources\BlockedIps;

use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Resources\BlockedIps\Pages\CreateBlockedIp;
use App\Filament\Resources\BlockedIps\Pages\ListBlockedIps;
use App\Models\BlockedIp;
use App\Models\User;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class BlockedIpResource extends Resource
{
    use AuthorizesArea;

    protected static function accessArea(): string
    {
        return 'clinic';
    }

    protected static ?string $model = BlockedIp::class;

    protected static ?string $slug = 'blocked-ips';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-no-symbol';

    protected static ?string $navigationLabel = 'Blokuoti IP';

    protected static ?string $modelLabel = 'Blokuotas IP';

    protected static ?string $pluralModelLabel = 'Blokuoti IP';

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('ip')
                    ->label('IP adresas')
                    ->required()
                    ->maxLength(45)
                    ->rules([
                        fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            $canonical = User::canonicalIp(is_string($value) ? $value : null);

                            if ($canonical === null) {
                                $fail('Neteisingas IP adresas.');

                                return;
                            }

                            if ($canonical === User::canonicalIp(request()->ip())) {
                                $fail('Negalima užblokuoti adreso, iš kurio dabar esate prisijungę.');
                            }
                        },
                    ]),

                Textarea::make('reason')
                    ->label('Priežastis')
                    ->rows(3)
                    ->maxLength(255)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('ip')
                    ->label('IP adresas')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('reason')
                    ->label('Priežastis')
                    ->placeholder('—')
                    ->wrap(),

                TextColumn::make('user_id')
                    ->label('Užblokavo')
                    ->getStateUsing(fn (BlockedIp $record): string => $record->user?->listedName() ?: 'Automatiškai'),

                TextColumn::make('created_at')
                    ->label('Laikas')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                DeleteAction::make()
                    ->label('Atblokuoti')
                    ->modalHeading('Atblokuoti IP')
                    ->modalSubmitActionLabel('Atblokuoti'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBlockedIps::route('/'),
            'create' => CreateBlockedIp::route('/create'),
        ];
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }
}
