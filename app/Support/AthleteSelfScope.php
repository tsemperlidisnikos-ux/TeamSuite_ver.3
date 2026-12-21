<?php

namespace App\Support;

use App\Models\Athlete;
use App\Models\Club;
use App\Models\User;
use Illuminate\Http\Request;

final class AthleteSelfScope
{
    public static function athleteFor(?User $user, ?Club $club): ?Athlete
    {
        if (! $user || ! $club || $user->is_platform_admin) {
            return null;
        }

        if ($user->roleInClub($club) !== Roles::ATHLETE) {
            return null;
        }

        return Athlete::query()->withoutGlobalScopes()
            ->where('club_id', $club->id)
            ->where(function ($query) use ($user) {
                $query->where('email', $user->email);
                if ($user->id) {
                    $query->orWhere('meta->user_id', $user->id);
                }
            })
            ->first();
    }

    /**
     * Class ids of the signed-in athlete.
     *
     * @return list<string>|null null = not an athlete (no class scope)
     */
    public static function classIdsFor(?User $user, ?Club $club): ?array
    {
        if (! $user || ! $club || $user->is_platform_admin) {
            return null;
        }

        if ($user->roleInClub($club) !== Roles::ATHLETE) {
            return null;
        }

        $athlete = self::athleteFor($user, $club);
        if (! $athlete) {
            return [];
        }

        $athlete->loadMissing('classes:id');

        return $athlete->classes
            ->pluck('id')
            ->filter()
            ->unique()
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();
    }

    /**
     * @return list<string>|null null = not an athlete (no class scope)
     */
    public static function classIdsForRequest(Request $request): ?array
    {
        $user = $request->user();
        $club = $request->attributes->get('currentClub') ?? $user?->activeClub;

        return self::classIdsFor($user, $club instanceof Club ? $club : null);
    }
}
