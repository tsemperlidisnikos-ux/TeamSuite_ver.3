<?php

namespace App\Services\Platform;

use App\Models\Club;
use App\Models\ClubSetting;
use App\Models\PlatformWaitlist;
use App\Models\User;
use App\Support\Roles;
use App\Support\UserPasswordVault;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WaitlistAccountProvisioner
{
    /**
     * @return array{club: Club, user: User, password: ?string, created_user: bool}
     */
    public function provision(PlatformWaitlist $row): array
    {
        return DB::transaction(function () use ($row): array {
            $locked = PlatformWaitlist::query()->whereKey($row->id)->lockForUpdate()->firstOrFail();

            $email = trim((string) $locked->email);
            if ($email === '') {
                throw ValidationException::withMessages([
                    'email' => 'Η αίτηση δεν έχει email για τον λογαριασμό του συλλόγου.',
                ]);
            }

            $existing = User::query()->where('email', $email)->first();
            if ($existing?->is_platform_admin) {
                throw ValidationException::withMessages([
                    'email' => 'Το email ανήκει στον διαχειριστή πλατφόρμας. Χρησιμοποιήστε άλλο email για τον σύλλογο.',
                ]);
            }

            $club = $this->resolveClub($locked);
            [$user, $password, $createdUser] = $this->resolveUser($locked, $club, $existing, $email);

            $locked->forceFill([
                'status' => 'approved',
                'club_id' => $club->id,
                'user_id' => $user->id,
            ])->save();

            return [
                'club' => $club,
                'user' => $user,
                'password' => $password,
                'created_user' => $createdUser,
            ];
        });
    }

    private function resolveClub(PlatformWaitlist $row): Club
    {
        if (filled($row->club_id)) {
            $existingClub = Club::query()->find($row->club_id);
            if ($existingClub) {
                if (! $existingClub->is_active) {
                    $existingClub->forceFill(['is_active' => true])->save();
                }

                ClubSetting::query()->firstOrCreate(
                    ['club_id' => $existingClub->id],
                    ['id' => (string) Str::uuid()],
                );

                return $existingClub;
            }
        }

        $name = trim((string) $row->club_name);
        if ($name === '') {
            $name = 'Σύλλογος';
        }

        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'slug' => $this->uniqueSlug($name),
            'enabled_modules' => ['*'],
            'is_active' => true,
        ]);

        ClubSetting::query()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
        ]);

        return $club;
    }

    /**
     * @return array{0: User, 1: ?string, 2: bool}
     */
    private function resolveUser(PlatformWaitlist $row, Club $club, ?User $existing, string $email): array
    {
        if (filled($row->user_id)) {
            $linked = User::query()->find($row->user_id);
            if ($linked && ! $linked->is_platform_admin) {
                $this->attachAdmin($linked, $club);

                return [$linked, null, false];
            }
        }

        if ($existing) {
            $this->attachAdmin($existing, $club);

            return [$existing, null, false];
        }

        $password = Str::password(12, symbols: false);
        $name = trim((string) $row->contact_name);
        if ($name === '') {
            $name = $club->name;
        }

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_reveal' => UserPasswordVault::seal($password),
            'email_verified_at' => now(),
            'is_platform_admin' => false,
            'active_club_id' => $club->id,
        ]);

        $this->attachAdmin($user, $club);

        return [$user, $password, true];
    }

    private function attachAdmin(User $user, Club $club): void
    {
        $user->clubs()->syncWithoutDetaching([
            $club->id => [
                'role' => Roles::ADMIN,
                'permissions' => json_encode([]),
                'finance_own_entries_only' => false,
                'is_active' => true,
            ],
        ]);

        if (! $user->active_club_id) {
            $user->forceFill(['active_club_id' => $club->id])->save();
        }
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'club';
        }

        $slug = $base;
        $suffix = 2;
        while (Club::query()->withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
