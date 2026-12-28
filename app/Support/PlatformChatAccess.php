<?php

namespace App\Support;

use App\Models\Club;
use App\Models\User;

final class PlatformChatAccess
{
    public static function canUse(?User $user, ?Club $club): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->is_platform_admin) {
            return true;
        }

        if (! $club) {
            return false;
        }

        $membership = $user->clubs()
            ->where('clubs.id', $club->id)
            ->wherePivot('is_active', true)
            ->first();

        $role = (string) ($membership?->pivot?->role ?? '');

        return in_array($role, [Roles::ADMIN, Roles::SECRETARIAT], true);
    }

    public static function denyUnlessAllowed(?User $user, ?Club $club): void
    {
        abort_unless(self::canUse($user, $club), 403, 'Η συνομιλία με την πλατφόρμα είναι διαθέσιμη μόνο σε διαχειριστή και γραμματεία.');
    }
}
