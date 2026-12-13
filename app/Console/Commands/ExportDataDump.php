<?php

namespace App\Console\Commands;

use App\Services\DataTransfer\DataDump;
use Illuminate\Console\Command;

class ExportDataDump extends Command
{
    protected $signature = 'data:export {path? : Kur išsaugoti failą (numatyta storage/app/dumps/appoi-dump.ndjson.gz)}';

    protected $description = 'Eksportuoja visas lenteles į vieną failą, kurį galima įkelti puslapyje Sistema > Duomenų importas';

    public function handle(DataDump $dump): int
    {
        $path = $this->argument('path') ?: storage_path('app/dumps/appoi-dump.ndjson.gz');

        $counts = $dump->export($path);

        $this->table(['Lentelė', 'Eilučių'], collect($counts)->map(fn (int $count, string $table): array => [$table, $count])->values()->all());
        $this->info('Failas: '.$path.' ('.number_format(filesize($path) / 1048576, 1).' MB)');
        $this->warn('Faile yra pacientų duomenys ir raktai. Niekur jo nekelkite ir nekomituokite.');

        return self::SUCCESS;
    }
}
