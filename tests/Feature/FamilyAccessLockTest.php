<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\User;
use App\Services\Platform\PlatformConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class FamilyAccessLockTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{club: Club, otherClub: Club, admin: User, parent: User, athlete: User, otherParent: User, clubAdmin: User}
     */
    private function seedAccess(): array
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Locked Club',
            'slug' => 'locked-'.Str::random(6),
            'is_active' => true,
        ]);
        $otherClub = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Open Club',
            'slug' => 'open-'.Str::random(6),
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'is_platform_admin' => true,
        ]);

        $clubAdmin = $this->member($club, 'admin', 'club-admin@example.com');
        $parent = $this->member($club, 'parent', 'parent@example.com');
        $athlete = $this->member($club, 'athlete', 'athlete@example.com');
        $otherParent = $this->member($otherClub, 'parent', 'other-parent@example.com');

        return compact('club', 'otherClub', 'admin', 'parent', 'athlete', 'otherParent', 'clubAdmin');
    }

    private function member(Club $club, string $role, string $email): User
    {
        $user = User::factory()->create([
            'email' => $email,
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, [
            'role' => $role,
            'is_active' => true,
        ]);

        return $user;
    }

    public function test_platform_admin_locks_parent_and_athlete_access_for_selected_clubs(): void
    {
        ['club' => $club, 'otherClub' => $otherClub, 'admin' => $admin] = $this->seedAccess();

        $this->actingAs($admin)
            ->post(route('platform.settings.update'), [
                'familyAccessLocks' => [
                    $club->id => ['parents' => true, 'athletes' => true],
                    $otherClub->id => ['parents' => false, 'athletes' => false],
                    'missing-club' => ['parents' => true, 'athletes' => true],
                ],
            ])
            ->assertRedirect();

        $locks = app(PlatformConfigService::class)->get()['familyAccessLocks'];

        $this->assertSame([
            $club->id => ['parents' => true, 'athletes' => true],
        ], $locks);
    }

    public function test_club_admin_cannot_change_family_access_locks(): void
    {
        ['clubAdmin' => $clubAdmin, 'club' => $club] = $this->seedAccess();

        $this->actingAs($clubAdmin)
            ->post(route('platform.settings.update'), [
                'familyAccessLocks' => [
                    $club->id => ['parents' => true, 'athletes' => true],
                ],
            ])
            ->assertForbidden();

        $this->assertSame([], app(PlatformConfigService::class)->get()['familyAccessLocks']);
    }

    public function test_locked_parent_cannot_log_in(): void
    {
        ['club' => $club, 'parent' => $parent] = $this->seedAccess();
        app(PlatformConfigService::class)->update([
            'familyAccessLocks' => [
                $club->id => ['parents' => true, 'athletes' => false],
            ],
        ]);

        $this->post(route('login'), [
            'email' => $parent->email,
            'password' => 'password',
        ])->assertSessionHasErrors([
            'email' => 'Η πρόσβαση των γονέων είναι κλειστή για αυτόν τον σύλλογο.',
        ]);

        $this->assertGuest();
    }

    public function test_locked_athlete_cannot_open_the_athlete_portal(): void
    {
        ['club' => $club, 'athlete' => $athlete] = $this->seedAccess();
        app(PlatformConfigService::class)->update([
            'familyAccessLocks' => [
                $club->id => ['parents' => false, 'athletes' => true],
            ],
        ]);

        $this->actingAs($athlete)
            ->get(route('portal.athlete'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors([
                'email' => 'Η πρόσβαση των αθλητών είναι κλειστή για αυτόν τον σύλλογο.',
            ]);

        $this->assertGuest();
    }

    public function test_locked_parent_cannot_open_club_trainings(): void
    {
        ['club' => $club, 'parent' => $parent] = $this->seedAccess();
        $parent->clubs()->updateExistingPivot($club->id, [
            'permissions' => json_encode(['trainings', 'settings']),
        ]);
        app(PlatformConfigService::class)->update([
            'familyAccessLocks' => [
                $club->id => ['parents' => true, 'athletes' => false],
            ],
        ]);

        $this->actingAs($parent)
            ->get(route('admin.trainings.index'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_parent_of_an_unlocked_club_still_opens_the_parent_portal(): void
    {
        ['otherParent' => $otherParent, 'club' => $club] = $this->seedAccess();
        app(PlatformConfigService::class)->update([
            'familyAccessLocks' => [
                $club->id => ['parents' => true, 'athletes' => true],
            ],
        ]);

        $this->actingAs($otherParent)
            ->get(route('portal.parent'))
            ->assertOk();
    }

    public function test_club_admin_still_opens_the_dashboard_when_family_access_is_locked(): void
    {
        ['club' => $club, 'clubAdmin' => $clubAdmin] = $this->seedAccess();
        app(PlatformConfigService::class)->update([
            'familyAccessLocks' => [
                $club->id => ['parents' => true, 'athletes' => true],
            ],
        ]);

        $this->actingAs($clubAdmin)
            ->get(route('dashboard'))
            ->assertOk();
    }

    public function test_unlocking_parent_access_lets_the_parent_log_in_again(): void
    {
        ['club' => $club, 'parent' => $parent] = $this->seedAccess();
        $config = app(PlatformConfigService::class);
        $config->update([
            'familyAccessLocks' => [
                $club->id => ['parents' => true, 'athletes' => false],
            ],
        ]);
        $config->update([
            'familyAccessLocks' => [],
        ]);

        $this->post(route('login'), [
            'email' => $parent->email,
            'password' => 'password',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($parent);
    }
}
