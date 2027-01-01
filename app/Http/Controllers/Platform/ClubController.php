<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\LicensePackage;
use App\Models\Scopes\ClubScope;
use App\Support\ClubHome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ClubController extends Controller
{
    public function index(): Response
    {
        $clubs = Club::query()
            ->with('licensePackage:id,name,athlete_cap')
            ->withCount([
                'athletes as athletes_count' => fn ($query) => $query->withoutGlobalScope(ClubScope::class),
                'athletes as athletes_active_count' => fn ($query) => $query
                    ->withoutGlobalScope(ClubScope::class)
                    ->where('status', 'active'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (Club $club) => [
                'id' => $club->id,
                'name' => $club->name,
                'slug' => $club->slug,
                'is_active' => (bool) $club->is_active,
                'usage_starts_on' => $club->usage_starts_on?->toDateString(),
                'usage_ends_on' => $club->usage_ends_on?->toDateString(),
                'usage_open' => $club->usageAllowsWrites(),
                'usage_read_only' => $club->isUsageReadOnly(),
                'usage_read_only_until' => $club->usageReadOnlyEndsOn(),
                'usage_days_remaining' => $club->usageDaysRemaining(),
                'usage_warning' => $club->usageExpiryWarning(),
                'license_package_id' => $club->license_package_id,
                'license' => $club->licensePackage?->name,
                'athlete_cap' => $club->licensePackage?->athlete_cap,
                'athletes_count' => (int) $club->athletes_count,
                'athletes_active_count' => (int) $club->athletes_active_count,
            ]);

        return Inertia::render('Platform/Clubs', [
            'clubs' => $clubs,
            'packages' => LicensePackage::query()
                ->where('is_active', true)
                ->orderBy('athlete_cap')
                ->orderBy('name')
                ->get(['id', 'name', 'athlete_cap']),
        ]);
    }

    public function updateLicense(Request $request, string $id): RedirectResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        $data = $request->validate([
            'license_package_id' => ['nullable', 'string', 'exists:license_packages,id'],
        ]);

        $club = Club::query()->findOrFail($id);
        $club->forceFill([
            'license_package_id' => $data['license_package_id'] ?: null,
        ])->save();

        return back()->with('success', 'Το πακέτο αδειών ενημερώθηκε για «'.$club->name.'».');
    }

    public function updateUsage(Request $request, string $id): RedirectResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        $data = $request->validate([
            'usage_starts_on' => ['nullable', 'date'],
            'usage_ends_on' => [
                'nullable',
                'date',
                Rule::when(
                    filled($request->input('usage_starts_on')),
                    ['after_or_equal:usage_starts_on'],
                ),
            ],
        ], [
            'usage_ends_on.after_or_equal' => 'Η ημερομηνία λήξης πρέπει να είναι ίδια ή μετά την ημερομηνία έναρξης.',
        ]);

        $club = Club::query()->findOrFail($id);
        $club->forceFill([
            'usage_starts_on' => $data['usage_starts_on'] ?: null,
            'usage_ends_on' => $data['usage_ends_on'] ?: null,
        ])->save();

        return back()->with('success', 'Η περίοδος χρήσης ενημερώθηκε για «'.$club->name.'».');
    }

    public function activate(Request $request, string $id): RedirectResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        $club = Club::query()->findOrFail($id);
        $user = $request->user();

        $user->clubs()->syncWithoutDetaching([
            $club->id => [
                'role' => 'admin',
                'permissions' => json_encode([]),
                'finance_own_entries_only' => false,
                'is_active' => true,
            ],
        ]);
        $user->forceFill(['active_club_id' => $club->id])->save();

        if ($request->boolean('preview')) {
            $request->session()->put('platform_preview_club_id', $club->id);

            return redirect()->route('platform.dashboard', [
                'tab' => 'club',
                'item' => 'preview',
            ]);
        }

        $request->session()->forget('platform_preview_club_id');

        return redirect()
            ->route(ClubHome::routeName($user->fresh(['activeClub'])))
            ->with('success', 'Ενεργός σύλλογος: '.$club->name);
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        $club = Club::query()->findOrFail($id);
        abort_if($request->user()->active_club_id === $club->id, 422, 'Αλλάξτε ενεργό σύλλογο πριν τη διαγραφή.');

        $name = $club->name;
        $club->delete();

        return back()->with('success', 'Διαγράφηκε ο σύλλογος: '.$name);
    }
}
