<?php

namespace App\Services;

use App\Enums\ScheduleType;
use App\Models\WorkSchedule;
use Illuminate\Support\Carbon;

class WorkScheduleImporter
{
    /**
     * @param  iterable<int, array<string, mixed>>  $rows
     * @param  array<int, int>  $userIdsBySourceId
     */
    public function importMany(iterable $rows, ScheduleType $type, array $userIdsBySourceId): int
    {
        $now = now()->toDateTimeString();
        $existing = WorkSchedule::query()
            ->where('type', $type->value)
            ->get(['id', 'user_id', 'starts_at', 'ends_at'])
            ->keyBy(fn (WorkSchedule $schedule): string => $this->key($schedule->user_id, $schedule->starts_at->format('Y-m-d H:i:s')));

        $inserts = [];
        $count = 0;

        foreach ($rows as $row) {
            $mapped = $this->map($row, $type, $userIdsBySourceId, $now);

            if ($mapped === null) {
                continue;
            }

            $key = $this->key($mapped['user_id'], $mapped['starts_at']);
            $current = $existing->get($key);

            if ($current instanceof WorkSchedule) {
                if ($current->ends_at->format('Y-m-d H:i:s') !== $mapped['ends_at']) {
                    $current->fill([
                        'week_day' => $mapped['week_day'],
                        'time_start' => $mapped['time_start'],
                        'time_end' => $mapped['time_end'],
                        'ends_at' => $mapped['ends_at'],
                    ]);
                    $current->save();
                }

                $count++;

                continue;
            }

            $inserts[] = $mapped;
            $count++;

            if (count($inserts) === 200) {
                WorkSchedule::query()->insert($inserts);
                $inserts = [];
            }
        }

        if ($inserts !== []) {
            WorkSchedule::query()->insert($inserts);
        }

        return $count;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, int>  $userIdsBySourceId
     * @return array<string, mixed>|null
     */
    public function map(array $row, ScheduleType $type, array $userIdsBySourceId, ?string $now = null): ?array
    {
        $userId = $userIdsBySourceId[(int) ($row['user_id'] ?? 0)] ?? null;
        $span = $this->span($row);

        if ($userId === null || $span === null) {
            return null;
        }

        [$start, $end] = $span;
        $now ??= now()->toDateTimeString();

        return [
            'user_id' => $userId,
            'type' => $type->value,
            'week_day' => $start->isoWeekday(),
            'time_start' => $start->format('H:i'),
            'time_end' => $end->format('H:i'),
            'starts_at' => $start->format('Y-m-d H:i:s'),
            'ends_at' => $end->format('Y-m-d H:i:s'),
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private function span(array $row): ?array
    {
        $start = $this->moment($row['full_start_date'] ?? null);
        $end = $this->moment($row['full_end_date'] ?? null);

        if ($start === null || $end === null) {
            return null;
        }

        if (! $start->isSameDay($end)) {
            $clock = $this->clock($row['time_end'] ?? null);

            if ($clock !== null) {
                $sameDay = $start->copy()->setTime($clock[0], $clock[1]);

                if ($sameDay->greaterThan($start)) {
                    $end = $sameDay;
                }
            }
        }

        if ($end->lessThanOrEqualTo($start) || ! $start->isSameDay($end)) {
            return null;
        }

        return [$start, $end];
    }

    private function moment(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return Carbon::parse($value);
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private function clock(mixed $value): ?array
    {
        if (! is_string($value) || preg_match('/^(\d{2}):(\d{2})/', $value, $match) !== 1) {
            return null;
        }

        return [(int) $match[1], (int) $match[2]];
    }

    private function key(int $userId, string $startsAt): string
    {
        return $userId.'|'.$startsAt;
    }
}
