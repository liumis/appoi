<?php

namespace App\Filament\Pages;

use App\Enums\CustomerInformed;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Pages\Concerns\ManagesVisits;
use App\Models\Note;
use App\Models\User;
use App\Models\Visit;
use App\Support\PanelAccess;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\On;

class Reception extends Page
{
    use AuthorizesArea;
    use ManagesVisits;

    protected static function accessArea(): string
    {
        return 'clinic';
    }

    private const DAY_START = 7 * 60;

    private const DAY_END = 21 * 60;

    protected static ?string $slug = 'reception';

    protected static ?string $title = 'Registratūra';

    protected static ?string $navigationLabel = 'Registratūra';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-view-columns';

    protected static ?int $navigationSort = -1;

    protected string $view = 'filament.pages.reception';

    public string $date = '';

    public function mount(): void
    {
        $this->date = now()->toDateString();
    }

    public function previousDay(): void
    {
        $this->date = $this->selectedDay()->subDay()->toDateString();
    }

    public function nextDay(): void
    {
        $this->date = $this->selectedDay()->addDay()->toDateString();
    }

    public function goToday(): void
    {
        $this->date = now()->toDateString();
    }

    public function openSlot(int|string $cabinet, string $date, int|string $minute): void
    {
        $room = User::query()
            ->whereKey($cabinet)
            ->whereJsonContains('roles', UserRole::Room->value)
            ->where('status', UserStatus::Active->value)
            ->exceptAdministrators()
            ->first();
        $minute = (int) $minute;

        if (! $room || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || $minute < self::DAY_START || $minute >= self::DAY_END) {
            return;
        }

        $start = Carbon::parse($date, config('app.timezone'))->startOfDay()->addMinutes($minute);

        $this->openCreate(
            $start->format('Y-m-d\TH:i:s'),
            $start->copy()->addMinutes(30)->format('Y-m-d\TH:i:s'),
            $room->id,
        );
    }

    public function toggleInformed(int|string $visit): void
    {
        $record = Visit::query()->forCurrentUser()->find($visit);

        if (! $record) {
            return;
        }

        $record->update([
            'customer_informed' => $record->customer_informed ? null : CustomerInformed::Confirmed,
        ]);
    }

    public function toggleArrived(int|string $visit): void
    {
        $record = Visit::query()->forCurrentUser()->find($visit);

        if (! $record) {
            return;
        }

        $next = ! $record->arrived;

        $record->update([
            'arrived' => $next,
            'accepted' => $next ? (bool) $record->accepted : false,
        ]);
    }

    #[On('arrived-refresh')]
    public function refreshBoard(): void {}

    public function moveWithinColumn(int|string $visit, string $date, int|string $startMinute, int|string $endMinute): bool
    {
        $record = Visit::query()->forCurrentUser()->find($visit);
        $startMinute = (int) (round(((int) $startMinute) / 15) * 15);
        $endMinute = (int) (round(((int) $endMinute) / 15) * 15);

        if (
            ! $record
            || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1
            || $startMinute < self::DAY_START
            || $endMinute > self::DAY_END
            || $endMinute - $startMinute < 15
        ) {
            return false;
        }

        if ($record->visit_starts && $record->visit_ends && $record->visit_starts->diffInMinutes($record->visit_ends) > 12 * 60) {
            return false;
        }

        $day = Carbon::parse($date, (string) config('app.timezone'))->startOfDay();

        $record->update([
            'visit_starts' => $day->copy()->addMinutes($startMinute),
            'visit_ends' => $day->copy()->addMinutes($endMinute),
        ]);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function board(): array
    {
        $day = $this->selectedDay();
        $span = self::DAY_END - self::DAY_START;
        $windowStart = $day->copy()->addMinutes(self::DAY_START);
        $windowEnd = $day->copy()->addMinutes(self::DAY_END);
        $now = now();
        $today = $day->isSameDay($now);
        $nowMinutes = ($now->hour * 60 + $now->minute + $now->second / 60) - self::DAY_START;
        $cabinets = User::query()
            ->whereJsonContains('roles', UserRole::Room->value)
            ->where('status', UserStatus::Active->value)
            ->exceptAdministrators()
            ->ordered()
            ->get();
        $visits = Visit::query()
            ->forCurrentUser()
            ->with(['customer', 'visitType', 'doctor'])
            ->whereIn('cabinet_id', $cabinets->modelKeys())
            ->where('visit_starts', '<', $windowEnd)
            ->where('visit_ends', '>', $windowStart)
            ->orderBy('visit_starts')
            ->get()
            ->groupBy('cabinet_id');

        return [
            'date' => $day->toDateString(),
            'label' => $day->format('Y-m-d').', '.$this->weekday($day),
            'today' => $today,
            'now' => ($today && $nowMinutes >= 0 && $nowMinutes <= $span) ? $nowMinutes / $span * 100 : null,
            'nowLabel' => $now->format('H:i'),
            'notes' => Note::query()
                ->with('user')
                ->whereDate('date', $day->toDateString())
                ->orderBy('id')
                ->get()
                ->map(fn (Note $note): array => [
                    'author' => filled($note->name)
                        ? trim($note->name.' '.($note->surname ?? ''))
                        : $note->user?->listedName(),
                    'message' => trim((string) $note->message),
                ])
                ->all(),
            'hours' => $this->marks($span, 30),
            'slots' => $this->marks($span, 15),
            'columns' => $cabinets
                ->map(fn (User $cabinet): array => [
                    'id' => $cabinet->id,
                    'name' => $cabinet->listedName() ?: '—',
                    'visits' => $this->place($visits->get($cabinet->id, collect()), $day, $windowStart, $span, $today),
                ])
                ->all(),
        ];
    }

    protected function afterVisitSaved(): void {}

    private function selectedDay(): Carbon
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) !== 1) {
            $this->date = now()->toDateString();
        }

        return Carbon::parse($this->date, config('app.timezone'))->startOfDay();
    }

    private function weekday(Carbon $day): string
    {
        return [
            1 => 'pirmadienis',
            2 => 'antradienis',
            3 => 'trečiadienis',
            4 => 'ketvirtadienis',
            5 => 'penktadienis',
            6 => 'šeštadienis',
            7 => 'sekmadienis',
        ][$day->dayOfWeekIso];
    }

    /**
     * @return list<array{minute: int, top: float, height: float, label: string}>
     */
    private function marks(int $span, int $step): array
    {
        $marks = [];

        for ($minute = self::DAY_START; $minute < self::DAY_END; $minute += $step) {
            $marks[] = [
                'minute' => $minute,
                'top' => ($minute - self::DAY_START) / $span * 100,
                'height' => $step / $span * 100,
                'label' => sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60),
            ];
        }

        return $marks;
    }

    /**
     * @param  Collection<int, Visit>  $visits
     * @return list<array<string, mixed>>
     */
    private function place(Collection $visits, Carbon $day, Carbon $windowStart, int $span, bool $today): array
    {
        $placed = [];

        foreach ($visits as $visit) {
            $starts = $visit->visit_starts;
            $ends = $visit->visit_ends;

            if (! $starts || ! $ends) {
                continue;
            }

            $displayEnd = $ends;
            $storedEnd = null;

            if ($starts->diffInMinutes($ends) > 12 * 60) {
                if (! $starts->isSameDay($day)) {
                    continue;
                }

                $minutes = $visit->visitType?->default_time ?: 60;
                $storedEnd = $ends->format('Y-m-d H:i');
                $displayEnd = $starts->copy()->addMinutes(max(15, (int) $minutes));
            }

            $startMin = max(0, (int) round(($starts->getTimestamp() - $windowStart->getTimestamp()) / 60));
            $endMin = min($span, (int) round(($displayEnd->getTimestamp() - $windowStart->getTimestamp()) / 60));
            $endMin = max($startMin + 15, $endMin);
            $color = $this->eventColor($visit->visitType?->color);
            $now = now();

            $placed[] = [
                'id' => $visit->id,
                'startMin' => $startMin,
                'endMin' => min($span, $endMin),
                'time' => $starts->format('H:i').'–'.$ends->format('H:i'),
                'title' => $visit->customer?->displayName() ?: '—',
                'doctor' => $visit->doctor?->listedName(),
                'phone' => PanelAccess::seesPhones() ? $visit->customer?->phone : null,
                'informed' => $visit->customer_informed?->value,
                'arrived' => (bool) $visit->arrived,
                'accepted' => (bool) $visit->accepted,
                'locked' => $starts->diffInMinutes($ends) > 12 * 60,
                'past' => $today && $ends->lt($now),
                'current' => $today && $starts->lte($now) && $ends->gt($now),
                'color' => $color,
                'text' => $this->textColor($color),
                'tooltip' => collect([
                    ['text' => $starts->format('H:i').' – '.$ends->format('H:i')],
                    ['text' => $visit->customer?->displayName()],
                    ['text' => PanelAccess::seesPhones() ? $visit->customer?->phone : null],
                    ['text' => $visit->visitType?->name, 'bold' => true],
                    ['text' => collect([$visit->doctor?->listedName(), $visit->cabinet?->listedName()])->filter()->implode(' · ')],
                    ['text' => $this->informedLabel($visit->customer_informed?->value)],
                    ['text' => $visit->accepted ? 'Priimtas' : ($visit->arrived ? 'Atvyko' : null)],
                    ['text' => $storedEnd ? 'Įrašyta pabaiga '.$storedEnd : null],
                    ['text' => filled($visit->comment) ? 'Komentaras: '.Str::limit(trim($visit->comment), 300) : null],
                ])->filter(fn (array $line): bool => filled($line['text']))->values()->all(),
            ];
        }

        usort($placed, fn (array $left, array $right): int => $left['startMin'] <=> $right['startMin'] ?: $left['endMin'] <=> $right['endMin']);

        $laneEnds = [];

        foreach ($placed as &$item) {
            $lane = 0;

            while (isset($laneEnds[$lane]) && $laneEnds[$lane] > $item['startMin']) {
                $lane++;
            }

            $laneEnds[$lane] = $item['endMin'];
            $item['lane'] = $lane;
        }

        unset($item);

        foreach ($placed as &$item) {
            $columns = 1;

            foreach ($placed as $other) {
                if ($other['startMin'] < $item['endMin'] && $other['endMin'] > $item['startMin']) {
                    $columns = max($columns, $other['lane'] + 1);
                }
            }

            $item['left'] = $item['lane'] / $columns * 100;
            $item['width'] = 100 / $columns;
            $item['top'] = $item['startMin'] / $span * 100;
            $item['height'] = ($item['endMin'] - $item['startMin']) / $span * 100;
        }

        unset($item);

        return $placed;
    }

    private function informedLabel(?string $value): ?string
    {
        return match ($value) {
            CustomerInformed::Confirmed->value => 'Patvirtinta',
            CustomerInformed::SmsSent->value => 'Išsiųstas SMS',
            CustomerInformed::NotAnswered->value => 'Nepakėlė',
            default => null,
        };
    }

    private function eventColor(?string $color): string
    {
        return (is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1)
            ? $color
            : '#3a87ad';
    }

    private function textColor(string $hex): string
    {
        $red = hexdec(substr($hex, 1, 2));
        $green = hexdec(substr($hex, 3, 2));
        $blue = hexdec(substr($hex, 5, 2));
        $luminance = (0.299 * $red + 0.587 * $green + 0.114 * $blue) / 255;

        return $luminance > 0.62 ? '#222222' : '#ffffff';
    }
}
