<?php

namespace App\Services\DataTransfer;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Vienkartinis duomenų perkėlimas tarp duomenų bazių per vieną failą.
 *
 * Failas yra gzip suspaustas NDJSON: pirma eilutė su antrašte, toliau po vieną eilutę kiekvienam įrašui.
 * Šią klasę ir puslapį DataImport galima ištrinti, kai importas atliktas.
 */
class DataDump
{
    public const VERSION = 1;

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

    /**
     * Stulpeliai, kurie šifruoti vietiniu APP_KEY ir kitoje aplinkoje būtų nenuskaitomi.
     *
     * @var array<string, list<string>>
     */
    private const BLANKED = [
        'company_settings' => ['sms_gateway_key'],
    ];

    /**
     * Lentelės eilės tvarka: vizitai prieš vartotojus, vartotojai paskutiniai,
     * kad prisijungęs vartotojas išliktų iki pat galo.
     *
     * @return list<string>
     */
    public static function tables(?string $connection = null): array
    {
        $tables = collect(Schema::connection($connection)->getTableListing(schemaQualified: false))
            ->reject(fn (string $table): bool => in_array($table, self::SKIPPED, true))
            ->reject(fn (string $table): bool => in_array($table, ['visits', 'users'], true))
            ->sort()
            ->values()
            ->all();

        return [...$tables, 'visits', 'users'];
    }

    /**
     * @return array<string, int> eilučių skaičius pagal lentelę
     */
    public function export(string $path, ?string $connection = null): array
    {
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }

        $tables = self::tables($connection);
        $counts = [];

        foreach ($tables as $table) {
            $counts[$table] = DB::connection($connection)->table($table)->count();
        }

        $handle = gzopen($path, 'wb6');

        if ($handle === false) {
            throw new RuntimeException('Nepavyko sukurti failo.');
        }

        gzwrite($handle, $this->encode(['header' => ['version' => self::VERSION, 'tables' => $counts]]));

        foreach ($tables as $table) {
            foreach (DB::connection($connection)->table($table)->cursor() as $row) {
                $row = (array) $row;

                foreach (self::BLANKED[$table] ?? [] as $column) {
                    if (array_key_exists($column, $row)) {
                        $row[$column] = null;
                    }
                }

                gzwrite($handle, $this->encode(['t' => $table, 'r' => $row]));
            }
        }

        gzclose($handle);

        return $counts;
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private function encode(array $line): string
    {
        return json_encode($line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    }
}
