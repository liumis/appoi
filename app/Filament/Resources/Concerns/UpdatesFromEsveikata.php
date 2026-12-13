<?php

namespace App\Filament\Resources\Concerns;

use App\Models\CompanySetting;
use App\Services\Espbi\CatalogSync;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use RuntimeException;

trait UpdatesFromEsveikata
{
    abstract protected function syncCatalog(CatalogSync $sync): array;

    protected function esveikataSyncAction(): Action
    {
        return Action::make('update')
            ->label('Sinchronizuoti')
            ->icon('heroicon-o-arrow-down-tray')
            ->action(fn () => $this->updateFromEsveikata());
    }

    public function updateFromEsveikata(): void
    {
        if (! CompanySetting::espbiEnabled()) {
            Notification::make()
                ->title('ESPBI išjungta.')
                ->danger()
                ->send();

            return;
        }

        set_time_limit(180);

        try {
            $result = $this->syncCatalog(app(CatalogSync::class));
        } catch (RuntimeException $exception) {
            Notification::make()
                ->title($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        $title = $result['created'] === 0 && $result['updated'] === 0
            ? 'Naujų įrašų nėra.'
            : "Naujų: {$result['created']}. Atnaujintų pavadinimų: {$result['updated']}.";

        Notification::make()
            ->title($title)
            ->success()
            ->send();
    }
}
