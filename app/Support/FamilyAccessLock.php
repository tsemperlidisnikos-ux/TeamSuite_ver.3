<?php

namespace App\Support;

use App\Models\Club;
use App\Models\User;
use App\Services\Platform\PlatformConfigService;

class FamilyAccessLock
{
    public function __construct(
        private readonly PlatformConfigService $config,
    ) {}

    /**
     * @return array<string, array{parents: bool, athletes: bool}>
     */
    public function locks(): array
    {
        $stored = $this->config->get()['familyAccessLocks'] ?? [];

        return self::sanitize(is_array($stored) ? $stored : []);
    }

    /**
     * @param  array<mixed, mixed>  $raw
     * @return array<string, array{parents: bool, athletes: bool}>
     */
    public static function sanitize(array $raw): array
    {
        $locks = [];

        foreach ($raw as $clubId => $flags) {
            $clubId = trim((string) $clubId);
            if ($clubId === '' || ! is_array($flags)) {
                continue;
            }

            $parents = filter_var($flags['parents'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $athletes = filter_var($flags['athletes'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if (! $parents && ! $athletes) {
                continue;
            }

            $locks[$clubId] = [
                'parents' => $parents,
                'athletes' => $athletes,
            ];
        }

        return $locks;
    }

    /**
     * Drop locks for clubs that no longer exist.
     *
     * @param  array<mixed, mixed>  $raw
     * @return array<string, array{parents: bool, athletes: bool}>
     */
    public static function sanitizeForExistingClubs(array $raw): array
    {
        $locks = self::sanitize($raw);
        if ($locks === []) {
            return [];
        }

        $existing = Club::query()
            ->whereIn('id', array_keys($locks))
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        return array_intersect_key($locks, array_fill_keys($existing, true));
    }

    /**
     * Message when every active membership is a locked parent or athlete role.
     * Switches the active club when another membership is still open.
     */
    public function denialMessage(?User $user): ?string
    {
        if (! $user || $user->is_platform_admin) {
            return null;
        }

        $memberships = $user->clubs()
            ->wherePivot('is_active', true)
            ->get();

        if ($memberships->isEmpty()) {
            return null;
        }

        $currentId = (string) ($user->active_club_id ?? '');
        $current = $memberships->firstWhere('id', $currentId) ?? $memberships->first();
        $currentMessage = $this->messageForClub($current);
        if ($currentMessage === null) {
            $this->activateClub($user, $current);

            return null;
        }

        foreach ($memberships as $membership) {
            if ($this->messageForClub($membership) === null) {
                $this->activateClub($user, $membership);

                return null;
            }
        }

        return $currentMessage;
    }

    private function messageForClub(mixed $club): ?string
    {
        if (! $club instanceof Club) {
            return null;
        }

        $role = (string) ($club->pivot->role ?? '');
        $lock = $this->locks()[(string) $club->id] ?? null;
        if (! is_array($lock)) {
            return null;
        }

        if ($role === Roles::PARENT && ($lock['parents'] ?? false)) {
            return 'Η πρόσβαση των γονέων είναι κλειστή για αυτόν τον σύλλογο.';
        }

        if ($role === Roles::ATHLETE && ($lock['athletes'] ?? false)) {
            return 'Η πρόσβαση των αθλητών είναι κλειστή για αυτόν τον σύλλογο.';
        }

        return null;
    }

    private function activateClub(User $user, mixed $club): void
    {
        if (! $club instanceof Club) {
            return;
        }

        if ((string) $user->active_club_id === (string) $club->id) {
            return;
        }

        $user->forceFill(['active_club_id' => $club->id])->save();
    }
}
