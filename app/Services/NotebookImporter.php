<?php

namespace App\Services;

use App\Models\Note;
use Illuminate\Support\Facades\DB;

class NotebookImporter
{
    /**
     * @param  iterable<int, array<string, mixed>>  $rows
     * @param  array<int, int>  $userIdsBySourceId
     */
    public function importMany(iterable $rows, array $userIdsBySourceId = []): int
    {
        $batch = [];
        $count = 0;

        foreach ($rows as $row) {
            $mapped = $this->map($row, $userIdsBySourceId);

            if ($mapped === null) {
                continue;
            }

            $batch[] = $mapped;
            $count++;

            if (count($batch) === 40) {
                $this->store($batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            $this->store($batch);
        }

        $this->syncSqliteSequence();

        return $count;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, int>  $userIdsBySourceId
     * @return array<string, mixed>|null
     */
    public function map(array $row, array $userIdsBySourceId = []): ?array
    {
        $name = trim((string) ($row['name'] ?? ''));
        $date = $this->date($row['date_add'] ?? null);

        if ($name === '' || $date === null) {
            return null;
        }

        $sourceUserId = (int) ($row['fos_user_id'] ?? 0);
        $now = $row['date_add'] ? (string) $row['date_add'] : now()->toDateTimeString();

        return [
            'id' => (int) $row['id'],
            'date' => $date,
            'name' => $name,
            'surname' => $this->blankToNull($row['last_name'] ?? null),
            'phone' => $this->blankToNull($row['phone'] ?? null),
            'user_id' => $userIdsBySourceId[$sourceUserId] ?? null,
            'message' => $this->blankToNull($row['address'] ?? null) ?? '',
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function store(array $rows): void
    {
        Note::query()->upsert(
            $rows,
            ['id'],
            ['date', 'name', 'surname', 'phone', 'user_id', 'message', 'updated_at'],
        );
    }

    private function syncSqliteSequence(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        $max = (int) DB::table('notes')->max('id');

        if ($max < 1) {
            return;
        }

        DB::table('sqlite_sequence')->updateOrInsert(
            ['name' => 'notes'],
            ['seq' => $max],
        );
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || strlen($value) < 10) {
            return null;
        }

        $date = substr($value, 0, 10);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : null;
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
