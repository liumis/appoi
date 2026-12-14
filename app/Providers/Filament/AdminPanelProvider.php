<?php

namespace App\Providers\Filament;

use App\Filament\Auth\EmailAuthentication;
use App\Filament\Auth\Login;
use App\Filament\Auth\RequestPasswordReset;
use App\Filament\Pages\Calendar;
use App\Http\Middleware\ExpireLoginAfterOneDay;
use App\Http\Middleware\RejectBlockedIp;
use App\Models\User;
use App\Notifications\VerifyEmailAuthentication;
use App\Support\Impersonation;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login(Login::class)
            ->multiFactorAuthentication([
                EmailAuthentication::make()
                    ->codeExpiryMinutes(60)
                    ->codeNotification(VerifyEmailAuthentication::class),
            ], isRequired: false)
            ->passwordReset(RequestPasswordReset::class)
            ->profile()
            ->userMenuItems([
                Action::make('impersonate')
                    ->label('Prisijungti kaip…')
                    ->icon(Heroicon::OutlinedUserCircle)
                    ->visible(fn (): bool => Impersonation::canStart())
                    ->modalHeading('Prisijungti kaip kitas vartotojas')
                    ->modalDescription('Matysite sistemą taip, kaip ją mato pasirinktas vartotojas. Veiksmas įrašomas į žurnalą.')
                    ->modalSubmitActionLabel('Prisijungti')
                    ->schema([
                        Select::make('user_id')
                            ->label('Vartotojas')
                            ->options(fn (): array => Impersonation::targetOptions())
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (array $data) {
                        $target = User::query()->find($data['user_id'] ?? null);

                        if (! $target || ! Impersonation::start($target)) {
                            Notification::make()->title('Prisijungti kaip šis vartotojas negalima.')->danger()->send();

                            return null;
                        }

                        return redirect(Calendar::getUrl());
                    }),
                Action::make('stopImpersonating')
                    ->label(fn (): string => 'Grįžti į '.(Impersonation::impersonator()?->username ?? 'administratorių'))
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->visible(fn (): bool => Impersonation::active())
                    ->action(function () {
                        Impersonation::stop();

                        return redirect(Calendar::getUrl());
                    }),
            ])
            ->renderHook(
                PanelsRenderHook::BODY_START,
                fn (): string => Impersonation::active() ? view('filament.impersonation-banner')->render() : '',
            )
            ->brandName('appIO')
            ->brandLogo(asset('images/logo-black.png').'?v='.filemtime(public_path('images/logo-black.png')))
            ->darkModeBrandLogo(asset('images/logo-white.png').'?v='.filemtime(public_path('images/logo-white.png')))
            ->brandLogoHeight('2rem')
            ->colors([
                'primary' => Color::hex('#222222'),
                'warning' => Color::hex('#EB8027'),
                'danger' => Color::hex('#222222'),
            ])
            ->darkMode(false)
            ->maxContentWidth(Width::Full)
            ->sidebarWidth('15rem')
            ->sidebarFullyCollapsibleOnDesktop()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->homeUrl(fn (): string => Calendar::getUrl())
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                RejectBlockedIp::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                ExpireLoginAfterOneDay::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
