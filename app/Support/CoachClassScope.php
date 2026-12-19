<?php

namespace App\Support;

use App\Models\AcademyClass;
use App\Models\Club;
use App\Models\ClubSeason;
use App\Models\Coach;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class CoachClassScope
{
    /**
     * Active coach card for a club user: linked user_id, else matching email.
     */
    public static function resolveCoach(User $user, string $clubId): ?Coach
    {
        return Coach::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)->orWhere('email', $user->email);
            })
            ->where('is_active', true)
            ->first();
    }

    /**
     * Class ids visible to the coach.
     *
     * TeamSuite coach scope: classes of the coach sport in the active season.
     * A coach card without a sport falls back to classes assigned to that coach.
     *
     * @return list<string>|null null = not a coach (no class scope)
     */
    public static function classIdsFor(?User $user, ?Club $club): ?array
    {
        if (! $user || ! $club || $user->is_platform_admin) {
            return null;
        }

        if ($user->roleInClub($club) !== Roles::COACH) {
            return null;
        }

        $coach = self::resolveCoach($user, $club->id);
        if (! $coach) {
            return [];
        }

        $query = AcademyClass::query()->withoutGlobalScopes()
            ->where('club_id', $club->id);

        self::constrainToActiveSeason($query, $club->id);

        $sportKey = self::normalizeSport($coach->sport);
        $classes = $query->get(['id', 'sport', 'coach_id']);

        if ($sportKey !== '') {
            return $classes
                ->filter(fn (AcademyClass $class) => self::normalizeSport($class->sport) === $sportKey)
                ->map(fn (AcademyClass $class) => (string) $class->id)
                ->values()
                ->all();
        }

        return $classes
            ->filter(fn (AcademyClass $class) => (string) $class->coach_id === (string) $coach->id)
            ->map(fn (AcademyClass $class) => (string) $class->id)
            ->values()
            ->all();
    }

    /**
     * @return list<string>|null null = not a coach (no class scope)
     */
    public static function classIdsForRequest(Request $request): ?array
    {
        $user = $request->user();
        $club = $request->attributes->get('currentClub') ?? $user?->activeClub;

        return self::classIdsFor($user, $club);
    }

    public static function sportFor(?User $user, ?Club $club): ?string
    {
        if (! $user || ! $club || $user->is_platform_admin) {
            return null;
        }

        if ($user->roleInClub($club) !== Roles::COACH) {
            return null;
        }

        $coach = self::resolveCoach($user, $club->id);
        $sport = trim((string) ($coach?->sport ?? ''));

        return $sport !== '' ? $sport : null;
    }

    public static function sportForRequest(Request $request): ?string
    {
        $user = $request->user();
        $club = $request->attributes->get('currentClub') ?? $user?->activeClub;

        return self::sportFor($user, $club);
    }

    public static function allowsClass(?array $allowedClassIds, string $classId): bool
    {
        if ($allowedClassIds === null) {
            return true;
        }

        return in_array($classId, $allowedClassIds, true);
    }

    public static function sportsMatch(?string $left, ?string $right): bool
    {
        $leftKey = self::normalizeSport($left);
        $rightKey = self::normalizeSport($right);

        return $leftKey !== '' && $leftKey === $rightKey;
    }

    /**
     * @param  Builder<AcademyClass>  $query
     */
    private static function constrainToActiveSeason($query, string $clubId): void
    {
        $seasonCount = ClubSeason::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->count();

        if ($seasonCount === 0) {
            return;
        }

        $active = ClubSeason::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->where('is_active', true)
            ->orderByDesc('starts_on')
            ->first();

        if (! $active) {
            $today = now()->toDateString();
            $active = ClubSeason::query()->withoutGlobalScopes()
                ->where('club_id', $clubId)
                ->whereDate('starts_on', '<=', $today)
                ->whereDate('ends_on', '>=', $today)
                ->orderByDesc('starts_on')
                ->first();
        }

        if (! $active) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('club_season_id', $active->id);
    }

    private static function normalizeSport(?string $sport): string
    {
        $value = mb_strtolower(trim((string) $sport));

        return preg_replace('/\s+/u', ' ', $value) ?? $value;
    }
}
