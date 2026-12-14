<?php

namespace App\Console\Commands;

use App\Services\StickyNoteImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ImportStickyNotes extends Command
{
    protected $signature = 'notes:import-sticky
        {--payload= : Eilutė, kurią atspausdino komanda paleista su senąja duomenų baze}
        {--database=dantida_appoi_lt : Senoji MySQL duomenų bazė}
        {--host=127.0.0.1}
        {--port=3306}
        {--username=root}
        {--password=}';

    protected $description = 'Importuoja senus sticky_notes kaip dienos pranešimus. Be --payload skaito senąją bazę ir atspausdina eilutę kitai aplinkai';

    public function handle(StickyNoteImporter $importer): int
    {
        $payload = $this->option('payload');

        try {
            $rows = filled($payload) ? $importer->decode((string) $payload) : $this->legacyRows();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $result = DB::transaction(fn (): array => $importer->import($rows));

        $this->info("Sukurta: {$result['created']}. Praleista: {$result['skipped']}.");

        if (blank($payload)) {
            $this->newLine();
            $this->line('Eilutė kitai aplinkai:');
            $this->line($importer->encode($rows));
        }

        return self::SUCCESS;
    }

    /**
     * @return list<array{date: string, message: string, author_email: ?string}>
     */
    private function legacyRows(): array
    {
        $connection = 'sticky_note_import';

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
            ->table('sticky_notes')
            ->leftJoin('fos_user', 'fos_user.id', '=', 'sticky_notes.author')
            ->orderBy('sticky_notes.date')
            ->orderBy('sticky_notes.id')
            ->get(['sticky_notes.date', 'sticky_notes.text', 'fos_user.email', 'fos_user.email_canonical'])
            ->map(fn (object $row): array => [
                'date' => substr((string) $row->date, 0, 10),
                'message' => (string) $row->text,
                'author_email' => ($row->email_canonical ?: $row->email) ?: null,
            ])
            ->values()
            ->all();
    }
}
