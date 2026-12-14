<?php

namespace App\Livewire;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Models\Visit;
use App\Support\PanelAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Component;

class ArrivedQueue extends Component
{
    public string $layout = 'list';

    #[Reactive]
    public ?string $date = null;

    #[On('arrived-refresh')]
    public function refreshQueue(): void {}

    public function accept(int|string $visit): void
    {
        if (! PanelAccess::seesArrivedQueue()) {
            return;
        }

        $record = Visit::query()->forCurrentUser()->find($visit);

        if (! $record || ! $record->arrived || $record->accepted) {
            return;
        }

        $record->update(['accepted' => true]);

        $this->dispatch('arrived-refresh');
        $this->dispatch('calendar-refresh');
    }

    public function render()
    {
        if (! PanelAccess::seesArrivedQueue()) {
            return view('livewire.arrived-queue', [
                'rows' => [],
                'columns' => [],
                'visible' => false,
            ]);
        }

        $day = $this->day();
        $visits = Visit::query()
            ->forCurrentUser()
            ->with(['customer', 'cabinet', 'doctor'])
            ->where('arrived', true)
            ->whereDate('visit_starts', $day->toDateString())
            ->orderBy('accepted')
            ->orderBy('visit_starts')
            ->get();

        return view('livewire.arrived-queue', [
            'rows' => $visits->map(fn (Visit $visit): array => $this->row($visit))->all(),
            'columns' => $this->layout === 'cabinets' ? $this->columns($visits) : [],
            'visible' => true,
        ]);
    }

    private function day(): Carbon
    {
        if (! is_string($this->date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) !== 1) {
            return now()->startOfDay();
        }

        return Carbon::parse($this->date, config('app.timezone'))->startOfDay();
    }

    /**
     * @param  Collection<int, Visit>  $visits
     * @return list<array{id: int, name: string, rows: list<array<string, mixed>>}>
     */
    private function columns(Collection $visits): array
    {
        $grouped = $visits->groupBy('cabinet_id');

        return User::query()
            ->whereJsonContains('roles', UserRole::Room->value)
            ->where('status', '!=', UserStatus::Archived->value)
            ->exceptAdministrators()
            ->ordered()
            ->get()
            ->map(fn (User $cabinet): array => [
                'id' => $cabinet->id,
                'name' => $cabinet->listedName() ?: '—',
                'rows' => $grouped
                    ->get($cabinet->id, collect())
                    ->map(fn (Visit $visit): array => $this->row($visit))
                    ->all(),
            ])
            ->all();
    }

    /**
     * @return array{id: int, name: string, time: string, cabinet: ?string, doctor: ?string, accepted: bool}
     */
    private function row(Visit $visit): array
    {
        return [
            'id' => $visit->id,
            'name' => $visit->customer?->displayName() ?: '—',
            'time' => $visit->visit_starts?->timezone(config('app.timezone'))->format('H:i') ?? '',
            'cabinet' => $visit->cabinet?->listedName(),
            'doctor' => $visit->doctor?->listedName(),
            'accepted' => (bool) $visit->accepted,
        ];
    }
}
