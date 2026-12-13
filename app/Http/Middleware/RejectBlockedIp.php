<?php

namespace App\Http\Middleware;

use App\Models\BlockedIp;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RejectBlockedIp
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! BlockedIp::contains($request->ip())) {
            return $next($request);
        }

        if ($request->user() !== null) {
            Filament::auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->view('blocked-ip', status: 403);
    }
}
