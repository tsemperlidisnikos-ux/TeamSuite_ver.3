<?php

namespace App\Http\Middleware;

use App\Support\ClubHome;
use App\Support\ClubModuleAccess;
use App\Support\FamilyRoleAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureClubModule
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, ?string $module = null): Response
    {
        $user = $request->user();
        if (! $user) {
            abort(403);
        }

        if ($user->is_platform_admin) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();
        $moduleId = $module ?: ClubModuleAccess::moduleForRoute($routeName);
        $club = $request->attributes->get('currentClub') ?? $user->activeClub;

        if ($moduleId !== null && ! ClubModuleAccess::userCanAccessModule($user, $moduleId, $club)) {
            if ($request->expectsJson()) {
                abort(403, 'Δεν έχετε πρόσβαση σε αυτή την ενότητα.');
            }

            return redirect()->route(ClubHome::routeName($user));
        }

        if (FamilyRoleAccess::isFamily($request)) {
            if (! FamilyRoleAccess::familyMayOpenRoute($routeName, $moduleId)) {
                if ($request->expectsJson()) {
                    abort(403, 'Δεν έχετε πρόσβαση σε αυτή την ενότητα.');
                }

                return redirect()->route(ClubHome::routeName($user));
            }

            if (! $request->isMethodSafe() && ! FamilyRoleAccess::familyMayMutate($routeName)) {
                abort(403, 'Ο λογαριασμός σας μπορεί μόνο να βλέπει αυτή την ενότητα.');
            }
        }

        return $next($request);
    }
}
