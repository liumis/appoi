<?php

namespace App\Services;

use App\Enums\CustomerStatus;
use App\Models\Customer;
use Illuminate\Support\Facades\DB;

class ClientCustomerImporter
{
    /**
     * @param  iterable<int, array<string, mixed>>  $rows
     */
    public function importMany(iterable $rows): int
    {
        $now = now()->toDateTimeString();
        $batch = [];
        $count = 0;

        foreach ($rows as $row) {
            $batch[] = $this->map($row, $now);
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
     * @return array<string, mixed>
     */
    public function map(array $row, ?string $now = null): array
    {
        $now ??= now()->toDateTimeString();

        return [
            'id' => (int) $row['id'],
            'name' => trim((string) $row['name']),
            'surname' => $this->blankToNull($row['lastname'] ?? null),
            'phone' => $this->blankToNull($row['phone'] ?? null),
            'email' => $this->blankToNull($row['email'] ?? null),
            'comment' => $this->blankToNull($row['address'] ?? null),
            'birthdate' => $this->blankToNull($row['birth_data'] ?? null),
            'status' => ((int) ($row['is_achyve'] ?? 0)) === 1
                ? CustomerStatus::Archived->value
                : CustomerStatus::Active->value,
            'accept_sms' => ((int) ($row['allow_email_and_sms'] ?? 0)) === 1,
            'accept_email' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function store(array $rows): void
    {
        Customer::query()->upsert(
            $rows,
            ['id'],
            [
                'name',
                'surname',
                'phone',
                'email',
                'comment',
                'birthdate',
                'status',
                'accept_sms',
                'updated_at',
            ],
        );
    }

    private function syncSqliteSequence(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        $max = (int) DB::table('customers')->max('id');

        if ($max < 1) {
            return;
        }

        DB::table('sqlite_sequence')->updateOrInsert(
            ['name' => 'customers'],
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
