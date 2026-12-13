<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\ClientCustomerImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ImportClientCustomers extends Command
{
    protected $signature = 'customers:import-client
        {--database=dantida_appoi_lt : Source MySQL database}
        {--host=127.0.0.1}
        {--port=3306}
        {--username=root}
        {--password=}';

    protected $description = 'Importuoja client įrašus į customers. address keliauja į comment';

    public function handle(ClientCustomerImporter $importer): int
    {
        $connection = 'client_import';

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

        $before = Customer::query()->count();
        $processed = 0;

        try {
            DB::connection($connection)
                ->table('client')
                ->orderBy('id')
                ->chunk(200, function ($rows) use ($importer, &$processed): void {
                    $processed += $importer->importMany(
                        $rows->map(fn (object $row): array => (array) $row),
                    );
                });
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $created = Customer::query()->count() - $before;
        $updated = $processed - $created;

        $this->info("Sukurta: {$created}. Atnaujinta: {$updated}.");

        return self::SUCCESS;
    }
}
