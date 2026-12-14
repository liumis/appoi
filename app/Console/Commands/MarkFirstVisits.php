<?php

namespace App\Console\Commands;

use App\Services\FirstVisitMarker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class MarkFirstVisits extends Command
{
    protected $signature = 'visits:mark-first
        {--payload= : Eilutė, kurią atspausdino komanda paleista su senąja duomenų baze}
        {--database=dantida_appoi_lt : Senoji MySQL duomenų bazė}
        {--host=127.0.0.1}
        {--port=3306}
        {--username=root}
        {--password=}';

    protected $description = 'Pažymi pirminius vizitus pagal senosios sistemos is_first_time. Be --payload skaito senąją bazę ir atspausdina eilutę kitai aplinkai';

    public function handle(FirstVisitMarker $marker): int
    {
        $payload = $this->option('payload');

        try {
            $ids = filled($payload) ? $marker->decode((string) $payload) : $this->legacyIds();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $updated = DB::transaction(fn (): int => $marker->mark($ids));

        $this->info('Pažymėta: '.$updated.'. Sąraše: '.count($ids).'.');

        if (blank($payload)) {
            $this->newLine();
            $this->line('Eilutė kitai aplinkai:');
            $this->line('php artisan visits:mark-first --payload='.$marker->encode($ids));
        }

        return self::SUCCESS;
    }

    /**
     * @return list<int>
     */
    private function legacyIds(): array
    {
        $connection = 'first_visit_import';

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

        return DB::connection($connection)
            ->table('tasks')
            ->where('is_first_time', 1)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }
}
