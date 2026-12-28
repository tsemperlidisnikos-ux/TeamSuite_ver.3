<?php

namespace App\Support;

use App\Models\Club;
use App\Models\ParentAthleteLink;
use Illuminate\Http\Request;

final class FamilyRoleAccess
{
    public static function role(Request $request): ?string
    {
        $user = $request->user();
        if (! $user || $user->is_platform_admin) {
            return null;
        }

        $club = self::club($request);

        return $user->roleInClub($club);
    }

    public static function isFamily(Request $request): bool
    {
        return in_array(self::role($request), [Roles::PARENT, Roles::ATHLETE], true);
    }

    /**
     * @return list<string>
     */
    public static function permissions(Request $request): array
    {
        $user = $request->user();
        if (! $user) {
            return [];
        }

        return $user->permissionsInClub(self::club($request));
    }

    public static function can(Request $request, string $module): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }

        if ($user->is_platform_admin) {
            return true;
        }

        return in_array($module, self::permissions($request), true);
    }

    public static function requireModule(Request $request, string $module): void
    {
        abort_unless(self::can($request, $module), 403, 'Δεν έχετε πρόσβαση σε αυτή την ενότητα.');
    }

    public static function denyWrites(Request $request): void
    {
        abort_if(self::isFamily($request), 403, 'Ο λογαριασμός σας μπορεί μόνο να βλέπει αυτή την ενότητα.');
    }

    /**
     * Modules a parent or athlete may open when the platform admin grants them.
     *
     * @return list<string>
     */
    public static function familySafeModules(): array
    {
        return [
            'dashboard',
            'athletes',
            'classes',
            'calendar',
            'trainings',
            'matches',
            'schedule',
            'attendance',
            'announcements',
            'fees',
            'transactions',
            'rental',
            'photos',
            'partnerBusinesses',
            'settings',
        ];
    }

    /**
     * @param  list<string>  $modules
     * @return list<string>
     */
    public static function filterModulesForFamily(array $modules): array
    {
        return array_values(array_intersect($modules, self::familySafeModules()));
    }

    public static function familyMayOpenRoute(?string $routeName, ?string $moduleId): bool
    {
        if ($moduleId === 'dashboard') {
            return false;
        }

        if (is_string($routeName) && $routeName !== '') {
            foreach (['admin.settings.backup', 'admin.settings.gdpr', 'admin.settings.seasons.rollover', 'admin.receipts', 'admin.activity', 'admin.setup', 'admin.athlete-documents', 'admin.support-chat'] as $blocked) {
                if ($routeName === $blocked || str_starts_with($routeName, $blocked.'.')) {
                    return false;
                }
            }
        }

        if ($moduleId === null) {
            return true;
        }

        if ($routeName === 'admin.athletes.export') {
            return false;
        }

        return in_array($moduleId, self::familySafeModules(), true);
    }

    public static function familyMayMutate(?string $routeName): bool
    {
        return $routeName === 'admin.athletes.tab-view';
    }

    /**
     * Athlete ids visible to the signed-in parent or athlete. Null means not a family role.
     *
     * @return list<string>|null
     */
    public static function athleteIds(Request $request): ?array
    {
        $role = self::role($request);
        $club = self::club($request);
        $user = $request->user();

        if ($role === Roles::ATHLETE) {
            $athlete = AthleteSelfScope::athleteFor($user, $club);

            return $athlete ? [(string) $athlete->id] : [];
        }

        if ($role !== Roles::PARENT || ! $user || ! $club) {
            return null;
        }

        return ParentAthleteLink::query()->withoutGlobalScopes()
            ->where('club_id', $club->id)
            ->where('parent_user_id', $user->id)
            ->pluck('athlete_id')
            ->filter()
            ->unique()
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();
    }

    /**
     * Coach, parent, or athlete class scope. Null means the whole club.
     *
     * @return list<string>|null
     */
    public static function scopedClassIds(Request $request): ?array
    {
        $coachClassIds = CoachClassScope::classIdsForRequest($request);
        if ($coachClassIds !== null) {
            return $coachClassIds;
        }

        $parentClassIds = ParentChildScope::classIdsForRequest($request);
        if ($parentClassIds !== null) {
            return $parentClassIds;
        }

        return AthleteSelfScope::classIdsForRequest($request);
    }

    private static function club(Request $request): ?Club
    {
        $club = $request->attributes->get('currentClub');
        if ($club instanceof Club) {
            return $club;
        }

        $user = $request->user();

        return $user?->activeClub;
    }
}
