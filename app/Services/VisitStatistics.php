<?php

namespace App\Services;

use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class VisitStatistics
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{labels: list<string>, values: list<int|float>, label: string}|null
     */
    public function chart(array $filters): ?array
    {
        $from = Carbon::parse((string) $filters['date_from'])->startOfDay();
        $groupBy = (string) ($filters['group_by'] ?? 'doctor');
        $measure = (string) ($filters['measure'] ?? 'count');

        $visits = $this->visits($filters);

        if ($visits->isEmpty()) {
            return null;
        }

        $buckets = [];

        foreach ($visits as $visit) {
            [$key, $label] = $this->bucket($visit, $groupBy);

            if (! isset($buckets[$key])) {
                $buckets[$key] = ['label' => $label, 'count' => 0, 'seconds' => 0];
            }

            $buckets[$key]['count']++;
            $buckets[$key]['seconds'] += (int) abs($visit->visit_starts->diffInSeconds($visit->visit_ends));
        }

        uasort($buckets, fn (array $left, array $right): int => strcasecmp($left['label'], $right['label']));

        $labels = [];
        $values = [];

        foreach ($buckets as $bucket) {
            $labels[] = $bucket['label'];
            $values[] = $measure === 'duration'
                ? round($bucket['seconds'] / 3600, 1)
                : $bucket['count'];
        }

        return [
            'labels' => $labels,
            'values' => $values,
            'label' => $this->seriesLabel($measure, $groupBy, $from->toDateString(), Carbon::parse((string) $filters['date_until'])->toDateString()),
        ];
    }

    /**
     * Tos pačios atrankos vizitų trukmė valandomis, sugrupuota pagal vizito tipą.
     *
     * @param  array<string, mixed>  $filters
     * @return array{labels: list<string>, values: list<int|float>, label: string}|null
     */
    public function hoursByType(array $filters): ?array
    {
        $chart = $this->chart([
            ...$filters,
            'group_by' => 'type',
            'measure' => 'duration',
        ]);

        if ($chart === null) {
            return null;
        }

        $from = Carbon::parse((string) $filters['date_from'])->toDateString();
        $until = Carbon::parse((string) $filters['date_until'])->toDateString();
        $total = $this->formatHours((float) array_sum($chart['values']));
        $chart['label'] = 'Dirbtos valandos pagal vizito tipą'.$this->doctorScope($filters).' · iš viso '.$total.' val. ('.$from.' – '.$until.')';

        return $chart;
    }

    /**
     * Vieno ar kelių gydytojų pjūviai: suvestinė, dienos, tipai ir, kai jų daugiau, gydytojai.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>|null
     */
    public function dashboard(array $filters): ?array
    {
        $visits = $this->visits($filters);

        if ($visits->isEmpty()) {
            return null;
        }

        $from = Carbon::parse((string) $filters['date_from'])->startOfDay();
        $until = Carbon::parse((string) $filters['date_until'])->startOfDay();
        $days = [];
        $types = [];
        $doctors = [];
        $totalSeconds = 0;

        foreach ($visits as $visit) {
            $seconds = (int) abs($visit->visit_starts->diffInSeconds($visit->visit_ends));
            $totalSeconds += $seconds;
            $date = $visit->visit_starts->toDateString();
            $days[$date] ??= ['count' => 0, 'seconds' => 0];

            $days[$date]['count']++;
            $days[$date]['seconds'] += $seconds;

            $typeKey = (string) ($visit->visit_type_id ?? 0);
            $types[$typeKey] ??= [
                'name' => $visit->visitType?->name ?: '—',
                'color' => $this->typeColor($visit->visitType?->color),
                'count' => 0,
                'seconds' => 0,
            ];
            $types[$typeKey]['count']++;
            $types[$typeKey]['seconds'] += $seconds;

            $doctorKey = (string) ($visit->doctor_id ?? 0);
            $doctors[$doctorKey] ??= ['name' => $visit->doctor?->listedName() ?: '—', 'count' => 0, 'seconds' => 0];
            $doctors[$doctorKey]['count']++;
            $doctors[$doctorKey]['seconds'] += $seconds;
        }

        ksort($days);
        $workedDays = count(array_filter($days, fn (array $day): bool => $day['count'] > 0));
        $hours = round($totalSeconds / 3600, 1);

        $rows = [];
        $labels = [];
        $counts = [];
        $hourValues = [];

        foreach ($days as $date => $day) {
            $dayHours = round($day['seconds'] / 3600, 1);
            $labels[] = Carbon::parse($date)->format('m-d');
            $counts[] = $day['count'];
            $hourValues[] = $dayHours;

            if ($day['count'] === 0) {
                continue;
            }

            $rows[] = [
                'date' => $date,
                'count' => $day['count'],
                'hours' => $dayHours,
                'hours_label' => $this->formatHours($dayHours),
            ];
        }

        return [
            'title' => $this->title($filters, $from->toDateString(), $until->toDateString()),
            'summary' => [
                'count' => $visits->count(),
                'hours' => $hours,
                'hours_label' => $this->formatHours($hours),
                'days' => $workedDays,
                'average' => $workedDays === 0 ? 0.0 : round($hours / $workedDays, 1),
                'average_label' => $this->formatHours($workedDays === 0 ? 0 : $hours / $workedDays),
            ],
            'days' => [
                'labels' => $labels,
                'counts' => $counts,
                'hours' => $hourValues,
                'rows' => $rows,
            ],
            'types' => $typeRows = $this->rankedRows($types),
            'type_chart' => [
                'labels' => array_column($typeRows, 'name'),
                'hours' => array_column($typeRows, 'hours'),
                'counts' => array_column($typeRows, 'count'),
                'colors' => array_column($typeRows, 'color'),
            ],
            'doctors' => count($doctors) > 1 ? $this->rankedRows($doctors) : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function visits(array $filters): Collection
    {
        $from = Carbon::parse((string) $filters['date_from'])->startOfDay();
        $until = Carbon::parse((string) $filters['date_until'])->addDay()->startOfDay();
        $typeIds = array_values(array_filter((array) ($filters['visit_type_ids'] ?? [])));
        $doctorIds = array_values(array_filter((array) ($filters['doctor_ids'] ?? [])));
        $includeNonFunctional = (bool) ($filters['show_non_functional'] ?? false);

        return Visit::query()
            ->with(['doctor:id,name,surname', 'cabinet:id,name,surname', 'visitType:id,name,color'])
            ->where('visit_starts', '>=', $from)
            ->where('visit_starts', '<', $until)
            ->when($typeIds !== [], fn ($query) => $query->whereIn('visit_type_id', $typeIds))
            ->when($doctorIds !== [], fn ($query) => $query->whereIn('doctor_id', $doctorIds))
            ->when(! $includeNonFunctional, fn ($query) => $query->whereHas(
                'visitType',
                fn ($query) => $query->where('non_functional', false),
            ))
            ->get();
    }

    /**
     * @param  array<string, array{name: string, count: int, seconds: int, color?: string}>  $buckets
     * @return list<array{name: string, count: int, hours: float, hours_label: string, color?: string}>
     */
    private function rankedRows(array $buckets): array
    {
        $rows = [];

        foreach ($buckets as $bucket) {
            $hours = round($bucket['seconds'] / 3600, 1);
            $row = [
                'name' => $bucket['name'],
                'count' => $bucket['count'],
                'hours' => $hours,
                'hours_label' => $this->formatHours($hours),
            ];

            if (isset($bucket['color'])) {
                $row['color'] = $bucket['color'];
            }

            $rows[] = $row;
        }

        usort($rows, function (array $left, array $right): int {
            $byHours = $right['hours'] <=> $left['hours'];

            return $byHours !== 0 ? $byHours : strcasecmp($left['name'], $right['name']);
        });

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function title(array $filters, string $from, string $until): string
    {
        $range = $from.' – '.$until;
        $ids = array_values(array_filter((array) ($filters['doctor_ids'] ?? [])));

        if ($ids === []) {
            return $range;
        }

        $names = User::query()
            ->whereKey($ids)
            ->get()
            ->map(fn (User $user): string => $user->listedName() ?: '—')
            ->sort(fn (string $left, string $right): int => strcasecmp($left, $right))
            ->values();

        if ($names->count() > 3) {
            return $names->count().' gydytojai · '.$range;
        }

        return $names->implode(', ').' · '.$range;
    }

    private function typeColor(mixed $color): string
    {
        $color = trim((string) $color);

        return preg_match('/^#[0-9A-Fa-f]{6}$/', $color) === 1 ? $color : '#222222';
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function bucket(Visit $visit, string $groupBy): array
    {
        return match ($groupBy) {
            'cabinet' => [
                'cabinet:'.($visit->cabinet_id ?? 0),
                $visit->cabinet?->listedName() ?: '—',
            ],
            'type' => [
                'type:'.($visit->visit_type_id ?? 0),
                $visit->visitType?->name ?: '—',
            ],
            default => [
                'doctor:'.($visit->doctor_id ?? 0),
                $visit->doctor?->listedName() ?: '—',
            ],
        };
    }

    private function seriesLabel(string $measure, string $groupBy, string $from, string $until): string
    {
        if ($measure === 'duration') {
            return match ($groupBy) {
                'cabinet' => 'Vizitų trukmė valandomis pagal kabinetą',
                'type' => 'Vizitų trukmė valandomis pagal paslaugą',
                default => 'Vizitų trukmė valandomis pagal gydytoją',
            };
        }

        $range = $from.' - '.$until;

        return match ($groupBy) {
            'cabinet' => 'Vizitų kiekis pagal kabinetą laikotarpyje: '.$range,
            'type' => 'Vizitų kiekis pagal paslaugą laikotarpyje: '.$range,
            default => 'Vizitų kiekis pagal daktarą laikotarpyje: '.$range,
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function doctorScope(array $filters): string
    {
        $ids = array_values(array_filter((array) ($filters['doctor_ids'] ?? [])));

        if (count($ids) !== 1) {
            return '';
        }

        $doctor = User::query()->find($ids[0]);

        $name = $doctor instanceof User ? $doctor->listedName() : null;

        return filled($name) ? ' · '.$name : '';
    }

    private function formatHours(float $hours): string
    {
        $rounded = round($hours, 1);

        if (abs($rounded - round($rounded)) < 0.05) {
            return (string) (int) round($rounded);
        }

        return number_format($rounded, 1, ',', '');
    }
}
