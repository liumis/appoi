<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\Visit;
use App\Models\WorkSchedule;
use App\Services\Espbi\EspbiDocuments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class UnsignedDocuments
{
    /**
     * @return Builder<Visit>
     */
    public static function query(?UserRole $role = null, ?int $userId = null): Builder
    {
        $role ??= PanelAccess::role();
        $userId ??= PanelAccess::user()?->id;

        $query = Visit::query()
            ->where(fn (Builder $query) => self::whereUnsigned($query))
            ->whereHas('doctor', fn (Builder $query) => $query->where('espbi_enabled', true));

        if ($role === UserRole::Doctor && $userId) {
            $query->where('doctor_id', $userId);
        }

        if ($role === UserRole::Room) {
            $doctors = self::doctorsOnDuty();
            $query->whereIn('doctor_id', $doctors === [] ? [0] : $doctors);
        }

        return $query;
    }

    /**
     * Vienas vizitas su keliais dokumentais tampa keliomis eilutėmis.
     *
     * @return Builder<Visit>
     */
    public static function documents(): Builder
    {
        $union = null;

        foreach (array_keys(self::labels()) as $document) {
            $part = self::query()
                ->select('visits.*')
                ->selectRaw("'{$document}' as document")
                ->where(fn (Builder $query) => self::whereDocument($query, $document));

            $union = $union === null ? $part : $union->unionAll($part);
        }

        return Visit::query()->fromSub($union, 'visits');
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'arrival' => 'Atvykimas',
            ...EspbiDocuments::LABELS,
        ];
    }

    public static function count(): int
    {
        $expressions = [];

        $expressions[] = 'case when espbi_arrived_at is null and arrival_prepared_at is not null then 1 else 0 end';

        foreach (array_keys(EspbiDocuments::LABELS) as $document) {
            $content = collect(EspbiDocuments::columns($document))
                ->map(fn (string $column): string => in_array($column, EspbiDocuments::DATE_COLUMNS, true)
                    ? "{$column} is not null"
                    : "({$column} is not null and {$column} != '')")
                ->implode(' or ');
            $expressions[] = "case when {$document}_signed_at is null and ({$content}) then 1 else 0 end";
        }

        $base = self::query()->toBase();
        $base->columns = null;

        return (int) $base->selectRaw('coalesce(sum('.implode(' + ', $expressions).'), 0) as aggregate')->value('aggregate');
    }

    /**
     * @param  Builder<Visit>  $query
     */
    public static function whereUnsigned(Builder $query): void
    {
        $query->where(function (Builder $query): void {
            foreach (array_keys(self::labels()) as $document) {
                $query->orWhere(fn (Builder $query) => self::whereDocument($query, $document));
            }
        });
    }

    /**
     * @param  Builder<Visit>  $query
     */
    public static function whereDocument(Builder $query, string $document): void
    {
        if ($document === 'arrival') {
            $query->whereNull('espbi_arrived_at')->whereNotNull('arrival_prepared_at');

            return;
        }

        $query->whereNull($document.'_signed_at')
            ->where(function (Builder $query) use ($document): void {
                foreach (EspbiDocuments::columns($document) as $column) {
                    $query->orWhere(function (Builder $query) use ($column): void {
                        $query->whereNotNull($column);

                        if (! in_array($column, EspbiDocuments::DATE_COLUMNS, true)) {
                            $query->where($column, '!=', '');
                        }
                    });
                }
            });
    }

    /**
     * Today and the previous working day. Monday looks back to Friday.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function dutyDays(?Carbon $today = null): array
    {
        $today = ($today ?? now())->timezone(config('app.timezone'))->startOfDay();
        $previous = $today->dayOfWeekIso === Carbon::MONDAY
            ? $today->copy()->subDays(3)
            : $today->copy()->subDay();

        return [$today, $previous];
    }

    /**
     * @return list<int>
     */
    public static function doctorsOnDuty(?Carbon $today = null): array
    {
        [$today, $previous] = self::dutyDays($today);

        return WorkSchedule::query()
            ->where(function (Builder $query) use ($today, $previous): void {
                foreach ([$today, $previous] as $day) {
                    $query->orWhere(function (Builder $query) use ($day): void {
                        $query->where('starts_at', '<', $day->copy()->endOfDay()->format('Y-m-d H:i:s'))
                            ->where('ends_at', '>', $day->copy()->startOfDay()->format('Y-m-d H:i:s'));
                    });
                }
            })
            ->pluck('user_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}
