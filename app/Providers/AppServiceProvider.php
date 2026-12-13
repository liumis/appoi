<?php

namespace App\Providers;

use App\Listeners\RecordLoginAttempt;
use App\Services\Espbi\ArrivalService;
use App\Services\Espbi\DocumentSigner;
use App\Services\Espbi\Espbi;
use App\Services\Espbi\EspbiLogContext;
use App\Services\Espbi\PrescriptionDocument;
use App\Services\Espbi\PreviewEncounter;
use App\Services\Espbi\PreviewSignedDocument;
use App\Services\Espbi\ReferralDocument;
use App\Services\Espbi\VisitDocument;
use App\Services\Mail\ApplyCompanyMail;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Tables\Table;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(EspbiLogContext::class);
        $this->app->bind(ArrivalService::class, fn (): ArrivalService => Espbi::pub()->arrivals());
        $this->app->bind(VisitDocument::class, fn (): VisitDocument => Espbi::pub()->visits());
        $this->app->bind(ReferralDocument::class, fn (): ReferralDocument => Espbi::pub()->referrals());
        $this->app->bind(PrescriptionDocument::class, fn (): PrescriptionDocument => Espbi::pub()->prescriptions());
        $this->app->bind(DocumentSigner::class, fn (): DocumentSigner => Espbi::pub()->signing());
        $this->app->bind(PreviewSignedDocument::class, fn (): PreviewSignedDocument => new PreviewSignedDocument(Espbi::pub()->client()));
        $this->app->bind(PreviewEncounter::class, fn (): PreviewEncounter => new PreviewEncounter(Espbi::pub()->client()));
    }

    public function boot(): void
    {
        DateTimePicker::configureUsing(function (DateTimePicker $picker): void {
            $picker
                ->defaultDateDisplayFormat('Y-m-d')
                ->defaultDateTimeDisplayFormat('Y-m-d H:i')
                ->defaultDateTimeWithSecondsDisplayFormat('Y-m-d H:i:s');
        });

        Table::configureUsing(function (Table $table): void {
            $table
                ->paginationPageOptions([50])
                ->defaultPaginationPageOption(50)
                ->modifyUngroupedRecordActionsUsing(fn (Action $action) => $action->iconButton());
        });

        Event::listen(Login::class, [RecordLoginAttempt::class, 'successful']);
        Event::listen(Failed::class, [RecordLoginAttempt::class, 'failed']);

        ApplyCompanyMail::apply();
    }
}
