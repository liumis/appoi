<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vienkartinis duomenų perkėlimas iš vietinės sqlite į Laravel Cloud MySQL.
 */
class PushDataToCloud extends Command
{
    protected $signature = 'data:push-to-cloud';

    protected $description = 'Vienkartinis visų lentelių perkėlimas iš vietinės sqlite į Cloud MySQL';

    /**
     * Jei tiksle šiose lentelėse jau yra duomenų, importas laikomas atliktu ir antrą kartą nevyksta.
     *
     * @var list<string>
     */
    private const GUARDS = ['customers', 'visits'];

    /**
     * Lentelės, kurių perkelti nereikia.
     *
     * @var list<string>
     */
    private const SKIPPED = [
        'migrations',
        'cache',
        'cache_locks',
        'sessions',
        'jobs',
        'job_batches',
        'failed_jobs',
        'password_reset_tokens',
        'sqlite_sequence',
    ];

    private const DATE_TYPES = ['date', 'datetime', 'timestamp', 'time'];

    public function handle(): int
    {
        $source = 'sqlite';
        $target = 'cloud';

        if (blank(config("database.connections.{$target}.host")) && config("database.connections.{$target}.driver") === 'mysql') {
            $this->error('Nenurodytas tikslo serveris. Į .env įrašykite CLOUD_DB_HOST, CLOUD_DB_DATABASE, CLOUD_DB_USERNAME ir CLOUD_DB_PASSWORD.');

            return self::FAILURE;
        }

        try {
            DB::connection($target)->getPdo();
        } catch (\Throwable $exception) {
            $this->error('Nepavyko prisijungti prie tikslo duomenų bazės: '.$exception->getMessage());

            return self::FAILURE;
        }

        $tables = $this->tables($source, $target);

        if ($tables === null) {
            return self::FAILURE;
        }

        foreach (self::GUARDS as $guard) {
            if (DB::connection($target)->table($guard)->exists()) {
                $this->error("Tiksle jau yra duomenų ({$guard}). Importas vykdomas tik vieną kartą, nieko nepakeista.");

                return self::FAILURE;
            }
        }

        Schema::connection($target)->disableForeignKeyConstraints();

        try {
            foreach ($tables as $table) {
                $this->copy($table, $source, $target);
            }
        } finally {
            Schema::connection($target)->enableForeignKeyConstraints();
        }

        return $this->verify($tables, $source, $target) ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return list<string>|null
     */
    private function tables(string $source, string $target): ?array
    {
        $tables = collect(Schema::connection($source)->getTableListing(schemaQualified: false))
            ->reject(fn (string $table): bool => in_array($table, self::SKIPPED, true))
            ->sort()
            ->values();

        $missing = $tables->reject(fn (string $table): bool => Schema::connection($target)->hasTable($table));

        if ($missing->isNotEmpty()) {
            $this->error('Tiksle nėra lentelių: '.$missing->implode(', ').'. Pirmiausia paleiskite php artisan migrate --force Cloud aplinkoje.');

            return null;
        }

        return $tables->all();
    }

    private function copy(string $table, string $source, string $target): void
    {
        $sourceColumns = Schema::connection($source)->getColumnListing($table);
        $targetColumns = collect(Schema::connection($target)->getColumns($table))->keyBy('name');
        $columns = array_values(array_filter($sourceColumns, fn (string $column): bool => $targetColumns->has($column)));

        $dateColumns = collect($columns)
            ->filter(fn (string $column): bool => in_array($targetColumns[$column]['type_name'], self::DATE_TYPES, true))
            ->all();

        DB::connection($target)->table($table)->truncate();

        $batchSize = max(1, min(200, intdiv(30000, max(1, count($columns)))));
        $batch = [];
        $copied = 0;

        $insert = function () use (&$batch, &$copied, $target, $table): void {
            if ($batch === []) {
                return;
            }

            DB::connection($target)->table($table)->insert($batch);
            $copied += count($batch);
            $batch = [];
        };

        foreach (DB::connection($source)->table($table)->select($columns)->cursor() as $row) {
            $batch[] = $this->normalize((array) $row, $dateColumns);

            if (count($batch) >= $batchSize) {
                $insert();
            }
        }

        $insert();

        $this->line("{$table}: perkelta {$copied}");
    }

    /**
     * MySQL atmeta tuščią eilutę ir nulinę datą datos stulpelyje.
     *
     * @param  array<string, mixed>  $row
     * @param  array<int, string>  $dateColumns
     * @return array<string, mixed>
     */
    private function normalize(array $row, array $dateColumns): array
    {
        foreach ($dateColumns as $column) {
            $value = $row[$column];

            if (is_string($value) && (trim($value) === '' || str_starts_with($value, '0000-00-00'))) {
                $row[$column] = null;
            }
        }

        return $row;
    }

    /**
     * @param  list<string>  $tables
     */
    private function verify(array $tables, string $source, string $target): bool
    {
        $mismatched = collect($tables)->filter(
            fn (string $table): bool => DB::connection($source)->table($table)->count() !== DB::connection($target)->table($table)->count(),
        );

        if ($mismatched->isNotEmpty()) {
            $this->error('Eilučių skaičius nesutampa: '.$mismatched->implode(', ').'.');

            return false;
        }

        $this->info('Viskas perkelta, eilučių skaičiai sutampa.');
        $this->warn('Vartotojai perkelti su vietiniais slaptažodžiais. Jei lokaliai buvo laikinas, pakeiskite jį Cloud aplinkoje.');

        return true;
    }
}
