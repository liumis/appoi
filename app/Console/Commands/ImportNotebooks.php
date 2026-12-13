<?php

namespace App\Console\Commands;

use App\Models\Note;
use App\Models\User;
use App\Services\NotebookImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class ImportNotebooks extends Command
{
    protected $signature = 'notes:import-notebooks
        {--database=dantida_appoi_lt : Source MySQL database}
        {--host=127.0.0.1}
        {--port=3306}
        {--username=root}
        {--password=}';

    protected $description = 'Importuoja notebooks įrašus į notes. address keliauja į komentarą';

    public function handle(NotebookImporter $importer): int
    {
        $connection = 'notebook_import';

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

        $before = Note::query()->count();

        try {
            $userIds = $this->userIds($connection);
            $rows = DB::connection($connection)
                ->table('notebooks')
                ->orderBy('id')
                ->get()
                ->map(fn (object $row): array => (array) $row);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $processed = DB::transaction(fn (): int => $importer->importMany($rows, $userIds));
        $created = Note::query()->count() - $before;
        $updated = $processed - $created;

        $this->info("Sukurta: {$created}. Atnaujinta: {$updated}.");

        return self::SUCCESS;
    }

    /**
     * @return array<int, int>
     */
    private function userIds(string $connection): array
    {
        $local = User::query()
            ->pluck('id', 'email')
            ->mapWithKeys(fn (int $id, string $email): array => [Str::lower($email) => $id]);

        $map = [];

        foreach (DB::connection($connection)->table('fos_user')->select('id', 'email', 'email_canonical')->get() as $user) {
            $email = Str::lower(trim((string) ($user->email_canonical ?: $user->email)));

            if ($email !== '' && $local->has($email)) {
                $map[(int) $user->id] = (int) $local[$email];
            }
        }

        return $map;
    }
}
