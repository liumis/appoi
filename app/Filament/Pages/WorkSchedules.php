<?php

namespace App\Filament\Pages;

use App\Enums\ScheduleType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Concerns\AuthorizesArea;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class WorkSchedules extends Page implements HasTable
{
    use AuthorizesArea;
    use InteractsWithTable;

    protected static function accessArea(): string
    {
        return 'clinic';
    }

    protected static ?string $slug = 'work-schedules';

    protected static ?string $title = 'Darbo grafikai';

    protected static ?string $navigationLabel = 'Darbo grafikai';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.work-schedules';

    public function table(Table $table): Table
    {
        return $table
            ->query($this->doctors())
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),

                TextColumn::make('name')
                    ->label('Vardas')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('surname')
                    ->label('Pavardė')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('role')
                    ->label('Tipas')
                    ->state('Gydytojas'),
            ])
            ->recordUrl(null)
            ->defaultSort('name')
            ->recordActionsColumnLabel('Grafikas')
            ->recordActions([
                $this->scheduleAction('work', ScheduleType::Work),
                $this->scheduleAction('online', ScheduleType::Online),
            ]);
    }

    private function scheduleAction(string $name, ScheduleType $type): Action
    {
        return Action::make($name)
            ->label($type->getLabel())
            ->icon($type === ScheduleType::Work ? 'heroicon-o-calendar-days' : 'heroicon-o-computer-desktop')
            ->size(Size::Small)
            ->url(fn (User $record): string => WorkScheduleCalendar::getUrl([
                'doctor' => $record,
                'type' => $type->value,
            ]));
    }

    private function doctors(): Builder
    {
        return User::query()
            ->where('status', '!=', UserStatus::Archived->value)
            ->whereJsonContains('roles', UserRole::Doctor->value)
            ->exceptAdministrators();
    }
}
