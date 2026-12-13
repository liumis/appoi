<?php

namespace App\Services\DataTransfer;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Importuoja DataDump failą dalimis, kad vienas užklausos laikas nebūtų viršytas.
 */
class DataImporter
{
    private const MARKER = 'data-import-done';

    /**
     * @var array<string, array<string, string>>
     */
    private array $columnTypes = [];

    public static function done(): bool
    {
        return Schema::hasTable('cache') && DB::table('cache')->where('key', self::MARKER)->exists();
    }

    /**
     * Išpakuoja įkeltą failą, patikrina jį ir išvalo lenteles (išskyrus vartotojus).
     *
     * @return array{header: array{version: int, tables: array<string, int>}, file: string}
     */
    public function start(string $archive, string $file): array
    {
        if (self::done()) {
            throw new RuntimeException('Importas jau atliktas, antrą kartą jis nevykdomas.');
        }

        $this->unpack($archive, $file);

        $handle = fopen($file, 'rb');
        $first = $handle ? fgets($handle) : false;

        if ($handle) {
            fclose($handle);
        }

        $header = $first === false ? null : (json_decode($first, true)['header'] ?? null);

        if (! is_array($header) || ($header['version'] ?? null) !== DataDump::VERSION) {
            throw new RuntimeException('Tai nėra tinkamas duomenų failas.');
        }

        $missing = collect(array_keys($header['tables']))->reject(fn (string $table): bool => Schema::hasTable($table));

        if ($missing->isNotEmpty()) {
            throw new RuntimeException('Duomenų bazėje nėra lentelių: '.$missing->implode(', ').'. Pirmiausia paleiskite migracijas.');
        }

        $this->withoutForeignKeys(function () use ($header): void {
            foreach (array_keys($header['tables']) as $table) {
                if ($table !== 'users') {
                    DB::table($table)->truncate();
                }
            }
        });

        return ['header' => $header, 'file' => $file];
    }

    /**
     * Įrašo eilutes nuo nurodytos failo vietos, kol baigiasi skirtas laikas.
     *
     * @return array{offset: int, finished: bool, imported: array<string, int>}
     */
    public function step(string $file, int $offset, int $seconds = 4): array
    {
        $handle = fopen($file, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Importo failo nebėra, pradėkite iš naujo.');
        }

        fseek($handle, $offset);

        $deadline = microtime(true) + $seconds;
        $imported = [];
        $batch = [];
        $table = null;
        $finished = false;
        $usersStarted = false;

        $this->withoutForeignKeys(function () use ($handle, $deadline, &$offset, &$imported, &$batch, &$table, &$finished, &$usersStarted): void {
            while (true) {
                $line = fgets($handle);

                if ($line === false) {
                    $finished = true;

                    break;
                }

                $decoded = json_decode($line, true, flags: JSON_THROW_ON_ERROR);

                if (isset($decoded['header'])) {
                    $offset = ftell($handle);

                    continue;
                }

                if ($decoded['t'] !== $table) {
                    $this->flush($table, $batch, $imported);

                    if ($decoded['t'] === 'users' && ! $usersStarted) {
                        $usersStarted = true;
                        DB::table('users')->truncate();
                    }

                    $table = $decoded['t'];
                }

                $batch[] = $decoded['r'];
                $offset = ftell($handle);

                if (count($batch) >= $this->batchSize($table, $decoded['r'])) {
                    $this->flush($table, $batch, $imported);
                }

                // Vartotojai yra paskutiniai ir maži, juos įrašome vienu kartu.
                if (! $usersStarted && microtime(true) >= $deadline) {
                    break;
                }
            }

            $this->flush($table, $batch, $imported);
        });

        fclose($handle);

        if ($finished) {
            $this->markDone();
        }

        return ['offset' => $offset, 'finished' => $finished, 'imported' => $imported];
    }

    /**
     * @param  array<string, int>  $expected
     * @return list<string> lentelės, kurių eilučių skaičius nesutampa
     */
    public function mismatches(array $expected): array
    {
        return collect($expected)
            ->filter(fn (int $count, string $table): bool => DB::table($table)->count() !== $count)
            ->keys()
            ->all();
    }

    private function unpack(string $archive, string $file): void
    {
        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0775, true);
        }

        $input = @gzopen($archive, 'rb');
        $output = fopen($file, 'wb');

        if ($input === false || $output === false) {
            throw new RuntimeException('Nepavyko atidaryti įkelto failo.');
        }

        while (! gzeof($input)) {
            fwrite($output, (string) gzread($input, 1024 * 1024));
        }

        gzclose($input);
        fclose($output);
    }

    /**
     * @param  array<int, array<string, mixed>>  $batch
     * @param  array<string, int>  $imported
     */
    private function flush(?string $table, array &$batch, array &$imported): void
    {
        if ($table === null || $batch === []) {
            return;
        }

        $types = $this->columnTypes($table);
        $rows = array_map(function (array $row) use ($types): array {
            $row = array_intersect_key($row, $types);

            foreach ($row as $column => $value) {
                if (in_array($types[$column], ['date', 'datetime', 'timestamp', 'time'], true)
                    && is_string($value)
                    && (trim($value) === '' || str_starts_with($value, '0000-00-00'))) {
                    $row[$column] = null;
                }
            }

            return $row;
        }, $batch);

        DB::table($table)->insert($rows);

        $imported[$table] = ($imported[$table] ?? 0) + count($rows);
        $batch = [];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function batchSize(string $table, array $row): int
    {
        return max(1, min(200, intdiv(30000, max(1, count($row)))));
    }

    /**
     * @return array<string, string>
     */
    private function columnTypes(string $table): array
    {
        return $this->columnTypes[$table] ??= collect(Schema::getColumns($table))
            ->mapWithKeys(fn (array $column): array => [$column['name'] => $column['type_name']])
            ->all();
    }

    private function markDone(): void
    {
        if (Schema::hasTable('cache')) {
            DB::table('cache')->updateOrInsert(['key' => self::MARKER], ['value' => '1', 'expiration' => 2147483647]);
        }
    }

    private function withoutForeignKeys(callable $callback): void
    {
        Schema::disableForeignKeyConstraints();

        try {
            $callback();
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
}
