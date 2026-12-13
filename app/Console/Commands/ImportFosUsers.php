<?php

namespace App\Console\Commands;

use App\Services\FosUserImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ImportFosUsers extends Command
{
    protected $signature = 'users:import-fos
        {--database=dantida_appoi_lt : Source MySQL database}
        {--host=127.0.0.1}
        {--port=3306}
        {--username=root}
        {--password=}';

    protected $description = 'Importuoja fos_user įrašus į users, nekuriant naujų laukų';

    public function handle(FosUserImporter $importer): int
    {
        $connection = 'fos_import';

        config([
            "database.connections.{$connection}" => [
                'driver' => 'mysql',
                'host' => (string) $this->option('host'),
                'port' => (string) $this->option('port'),
                'database' => (string) $this->option('database'),
                'username' => (string) $this->option('username'),
                'password' => (string) ($this->option('password') ?? ''),
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
            ],
        ]);

        DB::purge($connection);

        try {
            $rows = DB::connection($connection)
                ->table('fos_user')
                ->orderBy('id')
                ->get()
                ->map(fn (object $row): array => (array) $row);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $result = DB::transaction(fn (): array => $importer->importMany($rows));

        $this->info("Sukurta: {$result['created']}. Atnaujinta: {$result['updated']}. Paskutiniai prisijungimai: {$result['logins']}.");

        return self::SUCCESS;
    }
}
