<?php

namespace App\Http\Middleware;

use App\Models\Club;
use App\Support\ClubHome;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureClubUsagePeriod
{
    /**
     * @var list<string>
     */
    private const READ_ONLY_WRITE_EXCEPTIONS = [
        'logout',
        'activity.client',
        'admin.athletes.tab-view',
        'platform.users.leave',
    ];

    /**
     * @var list<string>
     */
    private const READ_ONLY_BLOCKED_GET_PREFIXES = [
        'admin.prints.*',
        'admin.prints.index',
        'admin.athletes.export',
        'admin.warehouse.export',
        'admin.finance.reports.export',
        'admin.finance.balance.export',
        'admin.settings.gdpr.dsar',
        'admin.receipts.export',
        'admin.settings.backup.download',
        'admin.activity.export',
    ];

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
        if ($message !== null) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => $message,
            ]);
        }

        if ($club?->isUsageReadOnly() && $this->isBlockedDuringReadOnly($request)) {
            $readOnlyMessage = $club->usageReadOnlyMessage() ?? 'Επιτρέπεται μόνο ανάγνωση.';

            if ($request->isMethodSafe()) {
                return redirect()
                    ->route(ClubHome::routeName($user))
                    ->with('error', $readOnlyMessage);
            }

            abort(403, $readOnlyMessage);
        }

        return $next($request);
    }

    private function isBlockedDuringReadOnly(Request $request): bool
    {
        if (! $request->isMethodSafe()) {
            return ! $request->routeIs(...self::READ_ONLY_WRITE_EXCEPTIONS);
        }

        foreach (self::READ_ONLY_BLOCKED_GET_PREFIXES as $routeName) {
            if ($request->routeIs($routeName)) {
                return true;
            }
        }

        return false;
    }
}
