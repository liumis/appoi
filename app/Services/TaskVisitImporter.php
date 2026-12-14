<?php

namespace App\Services;

use App\Enums\CustomerInformed;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Support\Facades\DB;

class TaskVisitImporter
{
    /**
     * @param  iterable<int, array<string, mixed>>  $rows
     */
    public function importTypes(iterable $rows): int
    {
        return $this->store($rows, 'visit_types', fn (array $row): array => $this->mapType($row), [
            'name',
            'color',
            'default_time',
            'updated_at',
        ]);
    }

    /**
     * @param  iterable<int, array<string, mixed>>  $rows
     * @param  array<int, int>  $userIdsByFosId
     */
    public function importVisits(iterable $rows, array $userIdsByFosId): int
    {
        return $this->store($rows, 'visits', fn (array $row): array => $this->mapVisit($row, $userIdsByFosId), [
            'author_id',
            'cabinet_id',
            'doctor_id',
            'customer_id',
            'visit_type_id',
            'visit_starts',
            'visit_ends',
            'comment',
            'customer_informed',
            'is_first_visit',
            'updated_at',
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function mapType(array $row): array
    {
        $now = now()->toDateTimeString();
        $color = $this->blankToNull($row['color'] ?? null);

        return [
            'id' => (int) $row['id'],
            'name' => trim((string) $row['name']),
            'color' => $color ?? '#3a87ad',
            'default_time' => (int) ($row['time'] ?? 30),
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, int>  $userIdsByFosId
     * @return array<string, mixed>
     */
    public function mapVisit(array $row, array $userIdsByFosId): array
    {
        $createdAt = $this->blankToNull($row['date_add'] ?? null) ?? now()->toDateTimeString();

        return [
            'id' => (int) $row['id'],
            'author_id' => $this->userId($userIdsByFosId, (int) $row['author_id']),
            'cabinet_id' => $this->userId($userIdsByFosId, (int) $row['cabinet_id']),
            'doctor_id' => $this->userId($userIdsByFosId, (int) $row['doctor_id']),
            'customer_id' => (int) $row['client_id'],
            'visit_type_id' => (int) $row['task_type_id'],
            'visit_starts' => (string) $row['date_start'],
            'visit_ends' => (string) $row['date_deadline'],
            'comment' => $this->blankToNull($row['description'] ?? null),
            'customer_informed' => $this->informed($row['is_called'] ?? null),
            'is_first_visit' => (int) ($row['is_first_time'] ?? 0) === 1,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ];
    }

    public function informed(mixed $value): ?string
    {
        return match ((int) $value) {
            1 => CustomerInformed::Confirmed->value,
            2 => CustomerInformed::NotAnswered->value,
            3 => CustomerInformed::SmsSent->value,
            default => null,
        };
    }

    /**
     * @param  array<int, int>  $userIdsByFosId
     */
    private function userId(array $userIdsByFosId, int $fosId): int
    {
        if (! isset($userIdsByFosId[$fosId])) {
            throw new \RuntimeException("Nerastas vartotojas fos_user id {$fosId}.");
        }

        return $userIdsByFosId[$fosId];
    }

    /**
     * @param  iterable<int, array<string, mixed>>  $rows
     * @param  callable(array<string, mixed>): array<string, mixed>  $map
     * @param  list<string>  $update
     */
    private function store(iterable $rows, string $table, callable $map, array $update): int
    {
        $batch = [];
        $count = 0;
        $model = $table === 'visits' ? Visit::class : VisitType::class;

        foreach ($rows as $row) {
            $batch[] = $map($row);
            $count++;

            if (count($batch) === 60) {
                $model::query()->upsert($batch, ['id'], $update);
                $batch = [];
            }
        }

        if ($batch !== []) {
            $model::query()->upsert($batch, ['id'], $update);
        }

        $this->syncSqliteSequence($table);

        return $count;
    }

    private function syncSqliteSequence(string $table): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        $max = (int) DB::table($table)->max('id');

        if ($max < 1) {
            return;
        }

        DB::table('sqlite_sequence')->updateOrInsert(
            ['name' => $table],
            ['seq' => $max],
        );
    }

    private function blankToNull(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
