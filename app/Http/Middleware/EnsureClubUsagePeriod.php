<?php

namespace App\Http\Middleware;

use App\Models\Club;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureClubUsagePeriod
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('logout', 'login')) {
            return $next($request);
        }

        $user = $request->user();
        if (! $user || $user->is_platform_admin) {
            return $next($request);
        }

        $clubId = $user->active_club_id;
        if (! $clubId) {
            return $next($request);
        }

        $club = Club::query()->find($clubId);
        $message = $club?->usageDenialMessage();
        if ($message === null) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors([
            'email' => $message,
        ]);
    }
}
