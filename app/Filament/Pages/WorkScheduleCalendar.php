<?php

namespace App\Filament\Pages;

use App\Enums\ScheduleType;
use App\Enums\UserRole;
use App\Filament\Concerns\AuthorizesArea;
use App\Models\User;
use App\Models\WorkSchedule;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Renderless;

class WorkScheduleCalendar extends Page
{
    use AuthorizesArea;

    protected static function accessArea(): string
    {
        return 'clinic';
    }

    protected static ?string $slug = 'work-schedules/{doctor}/{type}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.work-schedule-calendar';

    public int $doctorId = 0;

    public string $scheduleType = ScheduleType::Work->value;

    public function mount(int|string $doctor, string $type): void
    {
        $user = User::query()->exceptAdministrators()->findOrFail($doctor);
        $parsed = ScheduleType::tryFrom($type);

        abort_unless($parsed && $user->roles?->contains(UserRole::Doctor), 404);

        $this->doctorId = $user->id;
        $this->scheduleType = $parsed->value;
    }

    public function getTitle(): string
    {
        return ScheduleType::from($this->scheduleType)->getLabel().': '.($this->doctor()->listedName() ?: '—');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Grįžti')
                ->url(WorkSchedules::getUrl()),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    #[Renderless]
    public function events(string $start, string $end): array
    {
        $color = $this->doctor()->color ?: '#2f00ff';

        return WorkSchedule::query()
            ->where('user_id', $this->doctorId)
            ->where('type', $this->scheduleType)
            ->where('starts_at', '<', Carbon::parse($end))
            ->where('ends_at', '>', Carbon::parse($start))
            ->orderBy('starts_at')
            ->get()
            ->map(fn (WorkSchedule $schedule): array => [
                'id' => $schedule->id,
                'title' => $schedule->starts_at->format('H:i').' - '.$schedule->ends_at->format('H:i'),
                'start' => $schedule->starts_at->toIso8601String(),
                'end' => $schedule->ends_at->toIso8601String(),
                'backgroundColor' => $color,
                'borderColor' => $color,
            ])
            ->all();
    }

    #[Renderless]
    public function createSchedule(string $start, string $end): ?int
    {
        $span = $this->span($start, $end);

        if (! $span) {
            return null;
        }

        $schedule = new WorkSchedule([
            'user_id' => $this->doctorId,
            'type' => $this->scheduleType,
        ]);
        $schedule->place($span[0], $span[1]);
        $schedule->save();

        return $schedule->id;
    }

    #[Renderless]
    public function moveSchedule(int|string $schedule, string $start, string $end): bool
    {
        $record = $this->owned($schedule);
        $span = $this->span($start, $end);

        if (! $record || ! $span) {
            return false;
        }

        $record->place($span[0], $span[1]);
        $record->save();

        return true;
    }

    #[Renderless]
    public function cloneSchedule(int|string $schedule): ?int
    {
        $record = $this->owned($schedule);

        if (! $record) {
            return null;
        }

        $copy = $record->replicate();
        $copy->save();

        return $copy->id;
    }

    public function confirmDelete(int|string $schedule): void
    {
        if (! $this->owned($schedule)) {
            return;
        }

        $this->mountAction('deleteSchedule', [
            'schedule' => (int) $schedule,
        ]);
    }

    public function deleteScheduleAction(): Action
    {
        return Action::make('deleteSchedule')
            ->modalHeading('Pašalinti laiką')
            ->modalDescription(function (array $arguments): string {
                $record = $this->owned($arguments['schedule'] ?? 0);

                if (! $record) {
                    return 'Šio laiko nebėra.';
                }

                return 'Ar tikrai norite pašalinti šį laiką: '.$record->starts_at->format('Y-m-d H:i').' – '.$record->ends_at->format('Y-m-d H:i');
            })
            ->modalSubmitActionLabel('Taip')
            ->modalCancelActionLabel('Ne')
            ->color('danger')
            ->action(function (array $arguments): void {
                $this->owned($arguments['schedule'] ?? 0)?->delete();
                $this->dispatch('schedule-refresh');
            });
    }

    private function owned(int|string $schedule): ?WorkSchedule
    {
        return WorkSchedule::query()
            ->whereKey($schedule)
            ->where('user_id', $this->doctorId)
            ->where('type', $this->scheduleType)
            ->first();
    }

    private function doctor(): User
    {
        return User::query()->exceptAdministrators()->findOrFail($this->doctorId);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private function span(string $start, string $end): ?array
    {
        $startsAt = Carbon::parse($start);
        $endsAt = Carbon::parse($end);

        if ($endsAt->lessThanOrEqualTo($startsAt) || ! $startsAt->isSameDay($endsAt->copy()->subSecond())) {
            Notification::make()
                ->title('Žymėti galima tik vienoje dienoje')
                ->danger()
                ->send();

            return null;
        }

        return [$startsAt, $endsAt];
    }
}
