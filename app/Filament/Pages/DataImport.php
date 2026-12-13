<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AuthorizesArea;
use App\Services\DataTransfer\DataImporter;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;
use UnitEnum;

/**
 * Vienkartinis duomenų importas. Kai duomenys perkelti, šį puslapį ir App\Services\DataTransfer galima ištrinti.
 */
class DataImport extends Page
{
    use AuthorizesArea;
    use WithFileUploads;

    protected static function accessArea(): string
    {
        return 'settings';
    }

    protected static ?string $slug = 'data-import';

    protected static ?string $title = 'Duomenų importas';

    protected static ?string $navigationLabel = 'Duomenų importas';

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static ?int $navigationSort = 9;

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.data-import';

    public ?TemporaryUploadedFile $dump = null;

    public bool $running = false;

    public bool $finished = false;

    public int $offset = 0;

    public string $error = '';

    /**
     * @var array<string, int>
     */
    public array $expected = [];

    /**
     * @var array<string, int>
     */
    public array $imported = [];

    public function mount(): void
    {
        $this->finished = DataImporter::done();
    }

    public function start(): void
    {
        $this->error = '';

        if ($this->dump === null) {
            $this->error = 'Pasirinkite duomenų failą.';

            return;
        }

        try {
            $started = app(DataImporter::class)->start($this->dump->getRealPath(), $this->workFile());
        } catch (Throwable $exception) {
            $this->error = $exception->getMessage();

            return;
        }

        $this->expected = $started['header']['tables'];
        $this->imported = [];
        $this->offset = 0;
        $this->running = true;
    }

    public function step(): void
    {
        if (! $this->running) {
            return;
        }

        $importer = app(DataImporter::class);

        try {
            $result = $importer->step($this->workFile(), $this->offset);
        } catch (Throwable $exception) {
            $this->running = false;
            $this->error = 'Importas nutrūko: '.$exception->getMessage().' Galite pradėti iš naujo, lentelės išvalomos.';

            return;
        }

        $this->offset = $result['offset'];

        foreach ($result['imported'] as $table => $count) {
            $this->imported[$table] = ($this->imported[$table] ?? 0) + $count;
        }

        if (! $result['finished']) {
            return;
        }

        $this->running = false;
        $this->dump = null;
        @unlink($this->workFile());

        $mismatches = $importer->mismatches($this->expected);

        if ($mismatches !== []) {
            $this->error = 'Eilučių skaičius nesutampa: '.implode(', ', $mismatches).'.';

            return;
        }

        $this->finished = true;

        Notification::make()
            ->title('Duomenys perkelti')
            ->success()
            ->send();
    }

    public function progress(): int
    {
        $total = array_sum($this->expected);

        return $total === 0 ? 0 : (int) floor(array_sum($this->imported) / $total * 100);
    }

    private function workFile(): string
    {
        return Storage::disk('local')->path('import/dump.ndjson');
    }
}
