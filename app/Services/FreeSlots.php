<?php

namespace App\Services;

use App\Enums\ScheduleType;
use App\Models\Visit;
use App\Models\WorkSchedule;
use Illuminate\Support\Carbon;

class FreeSlots
{
    public const STEP_MINUTES = 15;

    public const HORIZON_DAYS = 28;

    public const LIMIT = 12;

    /**
     * @return list<array{starts: string, ends: string, date: string, weekday: string, time: string, label: string}>
     */
    public function search(int $doctorId, int $minutes, Carbon $from, int $limit = self::LIMIT): array
    {
        $minutes = max(self::STEP_MINUTES, $minutes);
        $day = $from->copy()->timezone((string) config('app.timezone'))->startOfDay();
        $today = now()->startOfDay();

        if ($day->lt($today)) {
            $day = $today->copy();
        }

        $notBefore = $day->isSameDay(now()) ? now() : $day->copy();
        $horizonEnd = $day->copy()->addDays(self::HORIZON_DAYS)->endOfDay();

        $work = $this->merge($this->workBlocks($doctorId, $notBefore, $horizonEnd));
        $busy = $this->merge($this->visitBlocks($doctorId, $notBefore, $horizonEnd));
        $slots = [];

        foreach ($work as [$blockStart, $blockEnd]) {
            foreach ($this->gaps($blockStart, $blockEnd, $busy) as [$gapStart, $gapEnd]) {
                $cursor = $this->align($gapStart->greaterThan($notBefore) ? $gapStart->copy() : $notBefore->copy());

                if ($cursor->lt($gapStart)) {
                    $cursor = $this->align($gapStart->copy());
                }

                while ($cursor->copy()->addMinutes($minutes)->lte($gapEnd)) {
                    $end = $cursor->copy()->addMinutes($minutes);
                    $slots[] = [
                        'starts' => $cursor->format('Y-m-d H:i'),
                        'ends' => $end->format('Y-m-d H:i'),
                        'date' => $cursor->format('Y-m-d'),
                        'weekday' => $this->weekday($cursor),
                        'time' => $cursor->format('H:i').'–'.$end->format('H:i'),
                        'label' => $this->label($cursor, $end),
                    ];

                    if (count($slots) >= $limit) {
                        return $slots;
                    }

                    $cursor->addMinutes(self::STEP_MINUTES);
                }
            }
        }

        return $slots;
    }

    /**
     * @return list<array{0: Carbon, 1: Carbon}>
     */
    private function workBlocks(int $doctorId, Carbon $from, Carbon $until): array
    {
        return WorkSchedule::query()
            ->where('user_id', $doctorId)
            ->where('type', ScheduleType::Work)
            ->where('starts_at', '<', $until)
            ->where('ends_at', '>', $from)
            ->orderBy('starts_at')
            ->get()
            ->map(fn (WorkSchedule $schedule): array => [
                $schedule->starts_at->copy()->max($from),
                $schedule->ends_at->copy()->min($until),
            ])
            ->all();
    }

    /**
     * @return list<array{0: Carbon, 1: Carbon}>
     */
    private function visitBlocks(int $doctorId, Carbon $from, Carbon $until): array
    {
        return Visit::query()
            ->with('visitType:id,default_time')
            ->where('doctor_id', $doctorId)
            ->where('visit_starts', '<', $until)
            ->where('visit_ends', '>', $from)
            ->orderBy('visit_starts')
            ->get()
            ->map(function (Visit $visit) use ($from, $until): array {
                $end = $visit->visit_ends->copy();

                if ($visit->visit_starts->diffInMinutes($visit->visit_ends) > 12 * 60) {
                    $minutes = max(self::STEP_MINUTES, (int) ($visit->visitType?->default_time ?: 60));
                    $end = $visit->visit_starts->copy()->addMinutes($minutes);
                }

                return [
                    $visit->visit_starts->copy()->max($from),
                    $end->min($until),
                ];
            })
            ->filter(fn (array $block): bool => $block[1]->gt($block[0]))
            ->values()
            ->all();
    }

    /**
     * @param  list<array{0: Carbon, 1: Carbon}>  $blocks
     * @return list<array{0: Carbon, 1: Carbon}>
     */
    private function merge(array $blocks): array
    {
        usort($blocks, fn (array $left, array $right): int => $left[0]->getTimestamp() <=> $right[0]->getTimestamp());

        $merged = [];

        foreach ($blocks as [$start, $end]) {
            if ($end->lte($start)) {
                continue;
            }

            if ($merged === []) {
                $merged[] = [$start, $end];

                continue;
            }

            $last = array_key_last($merged);

            if ($start->lte($merged[$last][1])) {
                if ($end->gt($merged[$last][1])) {
                    $merged[$last][1] = $end;
                }

                continue;
            }

            $merged[] = [$start, $end];
        }

        return $merged;
    }

    /**
     * @param  list<array{0: Carbon, 1: Carbon}>  $busy
     * @return list<array{0: Carbon, 1: Carbon}>
     */
    private function gaps(Carbon $start, Carbon $end, array $busy): array
    {
        $cursor = $start->copy();
        $gaps = [];

        foreach ($busy as [$busyStart, $busyEnd]) {
            if ($busyEnd->lte($cursor) || $busyStart->gte($end)) {
                continue;
            }

            if ($busyStart->gt($cursor)) {
                $gaps[] = [$cursor->copy(), $busyStart->copy()->min($end)];
            }

            if ($busyEnd->gt($cursor)) {
                $cursor = $busyEnd->copy();
            }

            if ($cursor->gte($end)) {
                return $gaps;
            }
        }

        if ($cursor->lt($end)) {
            $gaps[] = [$cursor, $end->copy()];
        }

        return $gaps;
    }

    private function align(Carbon $time): Carbon
    {
        $time = $time->copy()->second(0);
        $remainder = $time->minute % self::STEP_MINUTES;

        if ($remainder !== 0) {
            $time->addMinutes(self::STEP_MINUTES - $remainder);
        }

        return $time;
    }

    private function label(Carbon $start, Carbon $end): string
    {
        return $start->format('Y-m-d').', '.$this->weekday($start).', '.$start->format('H:i').'–'.$end->format('H:i');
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
}
