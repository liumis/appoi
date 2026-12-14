<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Impersonation;
use Carbon\Carbon;
use Carbon\Exceptions\InvalidFormatException;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ExpireLoginAfterOneDay
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $ipUser = Impersonation::impersonator() ?? $user;

        if ($request->session()->get('auth.via_remember') === true || ! $ipUser->allowsIp($request->ip())) {
            return $this->logout($request);
        }

        $version = $request->session()->get('auth.session_version');

        if (! is_numeric($version)) {
            $request->session()->put('auth.session_version', $user->session_version);
        } elseif ((int) $version !== (int) $user->session_version) {
            return $this->logout($request);
        }

        $loginAt = $request->session()->get('auth.login_at');

        if (! is_string($loginAt)) {
            $request->session()->put('auth.login_at', now()->toIso8601String());

            return $next($request);
        }

        try {
            $loggedInAt = Carbon::parse($loginAt);
        } catch (InvalidFormatException) {
            return $this->logout($request);
        }

        if ($loggedInAt->copy()->addDays($user->sessionDays())->isPast()) {
            return $this->logout($request);
        }

        return $next($request);
    }

    private function logout(Request $request): Response
    {
        Filament::auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->guest(Filament::getLoginUrl());
    }
}
