<?php

namespace App\Support;

use App\Models\Athlete;
use App\Models\Club;
use App\Models\ParentAthleteLink;
use App\Models\User;
use Illuminate\Http\Request;

final class ParentChildScope
{
    /**
     * Class ids of the parent's active linked children.
     *
     * @return list<string>|null null = not a parent (no class scope)
     */
    public static function classIdsFor(?User $user, ?Club $club): ?array
    {
        if (! $user || ! $club || $user->is_platform_admin) {
            return null;
        }

        if ($user->roleInClub($club) !== Roles::PARENT) {
            return null;
        }

        $athleteIds = ParentAthleteLink::query()->withoutGlobalScopes()
            ->where('club_id', $club->id)
            ->where('parent_user_id', $user->id)
            ->pluck('athlete_id')
            ->filter()
            ->unique()
            ->values();

        if ($athleteIds->isEmpty()) {
            return [];
        }

        $athletes = Athlete::query()->withoutGlobalScopes()
            ->with(['classes:id'])
            ->where('club_id', $club->id)
            ->whereIn('id', $athleteIds)
            ->where('status', '!=', 'inactive')
            ->get(['id']);

        return $athletes
            ->flatMap(fn (Athlete $athlete) => $athlete->classes->pluck('id'))
            ->filter()
            ->unique()
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();
    }

    /**
     * @return list<string>|null null = not a parent (no class scope)
     */
    public static function classIdsForRequest(Request $request): ?array
    {
        $user = $request->user();
        $club = $request->attributes->get('currentClub') ?? $user?->activeClub;

        return self::classIdsFor($user, $club);
    }

    public static function denyWrites(Request $request): void
    {
        abort_if(self::classIdsForRequest($request) !== null, 403);
    }

    /**
     * @param  list<string>  $classIds
     * @return list<string>
     */
    public static function queryIds(array $classIds): array
    {
        return $classIds === [] ? ['00000000-0000-0000-0000-000000000000'] : $classIds;
    }
}
