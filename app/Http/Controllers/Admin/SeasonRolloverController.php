<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithClubResource;
use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\ClubSeason;
use App\Services\Seasons\SeasonRolloverService;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SeasonRolloverController extends Controller
{
    use InteractsWithClubResource;

    public function __construct(
        private readonly SeasonRolloverService $rollover,
    ) {}

    public function show(Request $request): Response
    {
        $this->authorizeRollover($request);
        $clubId = $this->clubId($request);

        $seasons = ClubSeason::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->orderByDesc('starts_on')
            ->orderByDesc('created_at')
            ->get(['id', 'name', 'starts_on', 'ends_on', 'is_active']);

        $sourceSeasonId = $request->query('source_season_id');
        if (! is_string($sourceSeasonId) || $sourceSeasonId === '') {
            $sourceSeasonId = $seasons->firstWhere('is_active', true)?->id
                ?? $seasons->first()?->id;
        }

        $includeUnassigned = $request->boolean('include_unassigned_classes', true);

        return Inertia::render('Admin/Settings/SeasonRollover', [
            'seasons' => $seasons->map(fn (ClubSeason $season) => [
                'id' => $season->id,
                'name' => $season->name,
                'starts_on' => optional($season->starts_on)->format('Y-m-d'),
                'ends_on' => optional($season->ends_on)->format('Y-m-d'),
                'is_active' => (bool) $season->is_active,
            ])->values(),
            'sourceSeasonId' => $sourceSeasonId,
            'includeUnassigned' => $includeUnassigned,
            'preview' => $this->rollover->preview($clubId, $sourceSeasonId, $includeUnassigned),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeRollover($request);

        $data = $request->validate([
            'source_season_id' => ['nullable', 'uuid'],
            'include_unassigned_classes' => ['sometimes', 'boolean'],
            'name' => ['required', 'string', 'max:120'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'copy_classes' => ['sometimes', 'boolean'],
            'copy_rosters' => ['sometimes', 'boolean'],
            'copy_schedule' => ['sometimes', 'boolean'],
            'move_athletes' => ['sometimes', 'boolean'],
            'generate_fees' => ['sometimes', 'boolean'],
            'activate_new_season' => ['sometimes', 'boolean'],
        ]);

        $result = $this->rollover->run($this->clubId($request), $data, $request->user());

        return redirect()
            ->route('admin.settings.index', ['tab' => 'seasons'])
            ->with(
                'success',
                'Η σεζόν '.$result['season_name'].' άνοιξε με '.$result['copied_classes'].' τμήματα.',
            );
    }

    private function authorizeRollover(Request $request): void
    {
        $user = $request->user();
        $club = $request->attributes->get('currentClub') ?? $user?->activeClub;
        abort_unless($club instanceof Club, 403);

        $role = $user?->is_platform_admin ? Roles::PLATFORM_ADMIN : $user?->roleInClub($club);
        abort_unless(
            Roles::canRunSeasonRollover((bool) $user?->is_platform_admin, $role),
            403,
            'Δεν έχετε δικαίωμα ανοίγματος σεζόν.',
        );
    }
}
