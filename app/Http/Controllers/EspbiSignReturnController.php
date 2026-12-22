<?php

namespace App\Http\Controllers;

use App\Filament\Resources\Visits\VisitResource;
use App\Models\Visit;
use App\Services\Espbi\SignVisitDocuments;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Throwable;

class EspbiSignReturnController extends Controller
{
    public function __invoke(int $visit, SignVisitDocuments $documents): RedirectResponse
    {
        $record = Visit::query()->forCurrentUser()->findOrFail($visit);

        if (! $record->doctorUsesEspbi()) {
            Notification::make()
                ->title($record->doctor?->espbi_enabled === false ? 'Šiam gydytojui ESPBI išjungta.' : 'ESPBI išjungta.')
                ->danger()
                ->send();

            return redirect()->to(VisitResource::getUrl('edit', ['record' => $record]));
        }

        try {
            $next = $documents->complete($record);
        } catch (Throwable $exception) {
            Notification::make()
                ->title($exception->getMessage())
                ->danger()
                ->send();

            return redirect()->to(VisitResource::getUrl('edit', ['record' => $record]));
        }

        if (is_string($next)) {
            return redirect()->away($next);
        }

        Notification::make()
            ->title('Dokumentai pasirašyti. Tekstas ištrintas, liko data ir ESPBI numeris.')
            ->success()
            ->send();

        return redirect()->to(VisitResource::getUrl('edit', ['record' => $record]));
    }
}
