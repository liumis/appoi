<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TaskVisitImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ImportTaskVisits extends Command
{
    protected $signature = 'visits:import-tasks
        {--database=dantida_appoi_lt : Source MySQL database}
        {--host=127.0.0.1}
        {--port=3306}
        {--username=root}
        {--password=}';

    protected $description = 'Importuoja task_type į visit_types ir tasks į visits';

    public function handle(TaskVisitImporter $importer): int
    {
        $connection = 'task_import';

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
            $types = DB::connection($connection)->table('task_type')->orderBy('id')->get();
            $typeCount = $importer->importTypes($types->map(fn (object $row): array => (array) $row));
            $this->importUserColors($connection);

            $userIds = $this->userIdsByFosId($connection);
            $visitCount = 0;

            DB::connection($connection)
                ->table('tasks')
                ->orderBy('id')
                ->chunk(300, function ($rows) use ($importer, $userIds, &$visitCount): void {
                    $visitCount += $importer->importVisits(
                        $rows->map(fn (object $row): array => (array) $row),
                        $userIds,
                    );
                });
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Vizitų tipai: {$typeCount}. Vizitai: {$visitCount}.");

        return self::SUCCESS;
    }

    private function importUserColors(string $connection): void
    {
        $rows = DB::connection($connection)->table('fos_user')->get(['email_canonical', 'color']);

        foreach ($rows as $row) {
            $email = strtolower(trim((string) $row->email_canonical));
            $color = trim((string) $row->color);

            if ($email === '' || $color === '') {
                continue;
            }

            User::query()->where('email', $email)->update(['color' => $color]);
        }
    }

    /**
     * @return array<int, int>
     */
    private function userIdsByFosId(string $connection): array
    {
        $users = User::query()->pluck('id', 'email');
        $map = [];

        foreach (DB::connection($connection)->table('fos_user')->get(['id', 'email_canonical']) as $row) {
            $email = strtolower(trim((string) $row->email_canonical));
            $userId = $users[$email] ?? null;

            if ($userId === null) {
                throw new \RuntimeException("Nėra vartotojo su el. paštu {$email}.");
            }

            $map[(int) $row->id] = (int) $userId;
        }

        return $map;
    }
}
