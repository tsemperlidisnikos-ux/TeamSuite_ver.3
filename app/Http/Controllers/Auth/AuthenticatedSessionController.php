<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Club;
use App\Models\LoginActivity;
use App\Models\User;
use App\Services\Audit\ClubActivityLogger;
use App\Support\ClubHome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(Request $request): Response
    {
        $portalApp = $request->query('app');
        $portalApp = in_array($portalApp, ['parent', 'coach'], true) ? $portalApp : null;

        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
            'portalApp' => $portalApp,
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = $request->user();
        $usageMessage = $this->usageDenialMessage($user);
        if ($usageMessage !== null) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'email' => $usageMessage,
            ]);
        }

        if ($user) {
            LoginActivity::query()->create([
                'user_id' => $user->id,
                'club_id' => $user->active_club_id,
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 500),
                'logged_in_at' => now(),
            ]);

            if ($user->active_club_id) {
                app(ClubActivityLogger::class)->record(
                    (string) $user->active_club_id,
                    'auth.login',
                    'Σύνδεση στην εφαρμογή',
                    trim(($user->name ?? '').' · '.($user->email ?? '')),
                    'user',
                    (string) $user->id,
                    ['user_agent' => Str::limit((string) $request->userAgent(), 200)],
                    $user,
                );
            }
        }

        $portalApp = $request->input('portal_app');

        if ($portalApp === 'parent') {
            return redirect()->route('portal.parent');
        }
        if ($portalApp === 'coach') {
            return redirect()->route('portal.coach');
        }

        return redirect()->intended(route(ClubHome::routeName($user), absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user?->active_club_id) {
            app(ClubActivityLogger::class)->record(
                (string) $user->active_club_id,
                'auth.logout',
                'Αποσύνδεση από την εφαρμογή',
                trim(($user->name ?? '').' · '.($user->email ?? '')),
                'user',
                (string) $user->id,
                [],
                $user,
            );
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }

    private function usageDenialMessage(?User $user): ?string
    {
        if (! $user || $user->is_platform_admin || ! $user->active_club_id) {
            return null;
        }

        return Club::query()->find($user->active_club_id)?->usageDenialMessage();
    }
}
