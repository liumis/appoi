<?php

namespace App\Console\Commands;

use App\Enums\ScheduleType;
use App\Models\User;
use App\Services\WorkScheduleImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class ImportWorkSchedules extends Command
{
    protected $signature = 'schedules:import
        {--database=dantida_appoi_lt : Source MySQL database}
        {--host=127.0.0.1}
        {--port=3306}
        {--username=root}
        {--password=}';

    protected $description = 'Importuoja work_schedule ir online_schedule į darbo grafikus';

    public function handle(WorkScheduleImporter $importer): int
    {
        $connection = 'schedule_import';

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
            $userIds = $this->userIds($connection);
            $work = $this->rows($connection, 'work_schedule');
            $online = $this->rows($connection, 'online_schedule');
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $workCount = DB::transaction(fn (): int => $importer->importMany($work, ScheduleType::Work, $userIds));
        $onlineCount = DB::transaction(fn (): int => $importer->importMany($online, ScheduleType::Online, $userIds));

        $this->info("Darbo grafikas: {$workCount}. Online vizitai: {$onlineCount}.");

        return self::SUCCESS;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $connection, string $table): array
    {
        return DB::connection($connection)
            ->table($table)
            ->orderBy('id')
            ->get()
            ->map(fn (object $row): array => (array) $row)
            ->all();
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
