<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\User;
use App\Services\Backup\TeamSuiteBackupParser;
use App\Services\Backup\TeamSuiteBackupRestoreService;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClubUsagePeriodTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_can_set_a_club_usage_period(): void
    {
        $club = $this->makeClub();
        $admin = $this->makePlatformAdmin();

        $this->actingAs($admin)
            ->patch(route('platform.clubs.usage', $club->id), [
                'usage_starts_on' => '2027-01-01',
                'usage_ends_on' => '2027-12-31',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Η περίοδος χρήσης ενημερώθηκε για «'.$club->name.'».');

        $club->refresh();
        $this->assertSame('2027-01-01', $club->usage_starts_on?->toDateString());
        $this->assertSame('2027-12-31', $club->usage_ends_on?->toDateString());

        $this->actingAs($admin)
            ->get(route('platform.clubs.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Platform/Clubs')
                ->where('clubs.0.usage_starts_on', '2027-01-01')
                ->where('clubs.0.usage_ends_on', '2027-12-31')
            );
    }

    public function test_platform_admin_can_clear_a_club_usage_period(): void
    {
        $club = $this->makeClub([
            'usage_starts_on' => '2027-01-01',
            'usage_ends_on' => '2027-12-31',
        ]);
        $admin = $this->makePlatformAdmin();

        $this->actingAs($admin)
            ->patch(route('platform.clubs.usage', $club->id), [
                'usage_starts_on' => null,
                'usage_ends_on' => null,
            ])
            ->assertRedirect();

        $club->refresh();
        $this->assertNull($club->usage_starts_on);
        $this->assertNull($club->usage_ends_on);
    }

    public function test_usage_end_before_start_is_rejected(): void
    {
        $club = $this->makeClub();
        $admin = $this->makePlatformAdmin();

        $this->actingAs($admin)
            ->from(route('platform.clubs.index'))
            ->patch(route('platform.clubs.usage', $club->id), [
                'usage_starts_on' => '2027-06-01',
                'usage_ends_on' => '2027-05-01',
            ])
            ->assertRedirect(route('platform.clubs.index'))
            ->assertSessionHasErrors([
                'usage_ends_on' => 'Η ημερομηνία λήξης πρέπει να είναι ίδια ή μετά την ημερομηνία έναρξης.',
            ]);

        $this->assertNull($club->fresh()->usage_starts_on);
    }

    public function test_club_admin_cannot_set_a_club_usage_period(): void
    {
        $club = $this->makeClub();
        $user = $this->makeClubAdmin($club);

        $this->actingAs($user)
            ->patch(route('platform.clubs.usage', $club->id), [
                'usage_starts_on' => '2027-01-01',
                'usage_ends_on' => '2027-12-31',
            ])
            ->assertForbidden();

        $this->assertNull($club->fresh()->usage_starts_on);
    }

    public function test_club_admin_can_open_the_dashboard_on_the_last_usage_day(): void
    {
        Carbon::setTestNow('2027-06-30 12:00:00');
        $club = $this->makeClub([
            'usage_starts_on' => '2027-01-01',
            'usage_ends_on' => '2027-06-30',
        ]);
        $user = $this->makeClubAdmin($club);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk();
    }

    public function test_club_admin_can_open_the_dashboard_read_only_the_day_after_the_usage_period_ends(): void
    {
        Carbon::setTestNow('2027-07-01 09:00:00');
        $club = $this->makeClub([
            'usage_starts_on' => '2027-01-01',
            'usage_ends_on' => '2027-06-30',
        ]);
        $user = $this->makeClubAdmin($club);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('clubUsageReadOnly.message', 'Η χρήση της εφαρμογής για αυτόν τον σύλλογο έληξε στις 30/06/2027. Έως 07/07/2027 επιτρέπεται μόνο ανάγνωση, χωρίς καταχωρήσεις και εκτυπώσεις.')
            );
    }

    public function test_club_admin_cannot_save_settings_during_the_read_only_grace_period(): void
    {
        Carbon::setTestNow('2027-07-01 09:00:00');
        $club = $this->makeClub([
            'name' => 'Usage Club',
            'usage_starts_on' => '2027-01-01',
            'usage_ends_on' => '2027-06-30',
        ]);
        $user = $this->makeClubAdmin($club);

        $this->actingAs($user)
            ->post(route('admin.settings.club.update'), [
                'name' => 'Changed Club',
            ])
            ->assertForbidden();

        $this->assertSame('Usage Club', $club->fresh()->name);
    }

    public function test_club_admin_cannot_open_prints_during_the_read_only_grace_period(): void
    {
        Carbon::setTestNow('2027-07-03 09:00:00');
        $club = $this->makeClub([
            'usage_starts_on' => '2027-01-01',
            'usage_ends_on' => '2027-06-30',
        ]);
        $user = $this->makeClubAdmin($club);

        $this->actingAs($user)
            ->get(route('admin.prints.index'))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error', 'Η χρήση της εφαρμογής για αυτόν τον σύλλογο έληξε στις 30/06/2027. Έως 07/07/2027 επιτρέπεται μόνο ανάγνωση, χωρίς καταχωρήσεις και εκτυπώσεις.');
    }

    public function test_club_admin_can_still_open_the_dashboard_on_the_last_read_only_day(): void
    {
        Carbon::setTestNow('2027-07-07 09:00:00');
        $club = $this->makeClub([
            'usage_starts_on' => '2027-01-01',
            'usage_ends_on' => '2027-06-30',
        ]);
        $user = $this->makeClubAdmin($club);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk();
    }

    public function test_club_admin_is_logged_out_after_the_read_only_grace_period(): void
    {
        Carbon::setTestNow('2027-07-08 09:00:00');
        $club = $this->makeClub([
            'usage_starts_on' => '2027-01-01',
            'usage_ends_on' => '2027-06-30',
        ]);
        $user = $this->makeClubAdmin($club);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors([
                'email' => 'Η χρήση της εφαρμογής για αυτόν τον σύλλογο έληξε στις 30/06/2027.',
            ]);

        $this->assertGuest();
    }

    public function test_club_admin_can_log_in_during_the_read_only_grace_period(): void
    {
        Carbon::setTestNow('2027-07-02 09:00:00');
        $club = $this->makeClub([
            'usage_starts_on' => '2027-01-01',
            'usage_ends_on' => '2027-06-30',
        ]);
        $user = $this->makeClubAdmin($club);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }

    public function test_club_admin_cannot_log_in_before_the_usage_period_starts(): void
    {
        Carbon::setTestNow('2026-12-31 09:00:00');
        $club = $this->makeClub([
            'usage_starts_on' => '2027-01-01',
            'usage_ends_on' => '2027-12-31',
        ]);
        $user = $this->makeClubAdmin($club);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ])
            ->assertRedirect()
            ->assertSessionHasErrors([
                'email' => 'Η χρήση της εφαρμογής για αυτόν τον σύλλογο ξεκινά στις 01/01/2027.',
            ]);

        $this->assertGuest();
    }

    public function test_parent_can_open_the_portal_read_only_after_the_usage_period_ends(): void
    {
        Carbon::setTestNow('2027-07-01 09:00:00');
        $club = $this->makeClub([
            'usage_ends_on' => '2027-06-30',
        ]);
        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, [
            'role' => Roles::PARENT,
            'permissions' => json_encode([]),
            'finance_own_entries_only' => false,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('portal.parent'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('clubUsageReadOnly.read_only_until', '2027-07-07')
            );
    }

    public function test_parent_cannot_submit_an_absence_during_the_read_only_grace_period(): void
    {
        Carbon::setTestNow('2027-07-01 09:00:00');
        $club = $this->makeClub([
            'usage_ends_on' => '2027-06-30',
        ]);
        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, [
            'role' => Roles::PARENT,
            'permissions' => json_encode([]),
            'finance_own_entries_only' => false,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->post(route('portal.parent.absence'), [])
            ->assertForbidden();
    }

    public function test_parent_is_logged_out_after_the_read_only_grace_period(): void
    {
        Carbon::setTestNow('2027-07-08 09:00:00');
        $club = $this->makeClub([
            'usage_ends_on' => '2027-06-30',
        ]);
        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, [
            'role' => Roles::PARENT,
            'permissions' => json_encode([]),
            'finance_own_entries_only' => false,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('portal.parent'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors([
                'email' => 'Η χρήση της εφαρμογής για αυτόν τον σύλλογο έληξε στις 30/06/2027.',
            ]);

        $this->assertGuest();
    }

    public function test_platform_admin_can_still_open_the_clubs_page_after_a_club_usage_period_ends(): void
    {
        Carbon::setTestNow('2027-07-01 09:00:00');
        $this->makeClub([
            'usage_ends_on' => '2027-06-30',
        ]);
        $admin = $this->makePlatformAdmin();

        $this->actingAs($admin)
            ->get(route('platform.clubs.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Platform/Clubs')
                ->where('clubs.0.usage_open', false)
                ->where('clubs.0.usage_read_only', true)
            );
    }

    public function test_club_admin_sees_the_usage_period_in_settings(): void
    {
        Carbon::setTestNow('2027-06-15 12:00:00');
        $club = $this->makeClub([
            'usage_starts_on' => '2027-01-01',
            'usage_ends_on' => '2027-12-31',
        ]);
        $user = $this->makeClubAdmin($club);

        $this->actingAs($user)
            ->get(route('admin.settings.index', ['tab' => 'club']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Settings/Index')
                ->where('club.usage_starts_on', '2027-01-01')
                ->where('club.usage_ends_on', '2027-12-31')
                ->where('club.usage_open', true)
                ->where('club.usage_warning', null)
            );
    }

    public function test_club_settings_show_no_usage_limit_when_dates_are_empty(): void
    {
        $club = $this->makeClub();
        $user = $this->makeClubAdmin($club);

        $this->actingAs($user)
            ->get(route('admin.settings.index', ['tab' => 'club']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Settings/Index')
                ->where('club.usage_starts_on', null)
                ->where('club.usage_ends_on', null)
                ->where('club.usage_open', true)
            );
    }

    public function test_club_admin_sees_an_expiry_warning_seven_days_before_the_usage_period_ends(): void
    {
        Carbon::setTestNow('2027-12-24 09:00:00');
        $club = $this->makeClub([
            'usage_starts_on' => '2027-01-01',
            'usage_ends_on' => '2027-12-31',
        ]);
        $user = $this->makeClubAdmin($club);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('clubUsageAlert.days_remaining', 7)
                ->where('clubUsageAlert.message', 'Η χρήση της εφαρμογής για αυτόν τον σύλλογο λήγει σε 7 ημέρες, στις 31/12/2027.')
            );
    }

    public function test_club_settings_include_the_expiry_warning_when_the_period_ends_within_seven_days(): void
    {
        Carbon::setTestNow('2027-12-24 09:00:00');
        $club = $this->makeClub([
            'usage_starts_on' => '2027-01-01',
            'usage_ends_on' => '2027-12-31',
        ]);
        $user = $this->makeClubAdmin($club);

        $this->actingAs($user)
            ->get(route('admin.settings.index', ['tab' => 'club']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Settings/Index')
                ->where('club.usage_warning.days_remaining', 7)
                ->where('club.usage_warning.message', 'Η χρήση της εφαρμογής για αυτόν τον σύλλογο λήγει σε 7 ημέρες, στις 31/12/2027.')
            );
    }

    public function test_club_admin_does_not_see_an_expiry_warning_eight_days_before_the_usage_period_ends(): void
    {
        Carbon::setTestNow('2027-12-23 09:00:00');
        $club = $this->makeClub([
            'usage_starts_on' => '2027-01-01',
            'usage_ends_on' => '2027-12-31',
        ]);
        $user = $this->makeClubAdmin($club);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('clubUsageAlert', null)
            );
    }

    public function test_platform_admin_sees_clubs_whose_usage_period_ends_within_seven_days(): void
    {
        Carbon::setTestNow('2027-12-28 09:00:00');
        $this->makeClub([
            'name' => 'Ending Club',
            'usage_ends_on' => '2027-12-31',
        ]);
        $admin = $this->makePlatformAdmin();

        $this->actingAs($admin)
            ->get(route('platform.clubs.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Platform/Clubs')
                ->where('clubs.0.usage_days_remaining', 3)
                ->where('platformUsageExpiryAlert.message', 'Η περίοδος χρήσης λήγει σύντομα για: Ending Club (31/12/2027).')
            );
    }

    public function test_backup_restore_keeps_usage_dates_from_the_payload(): void
    {
        $json = file_get_contents(base_path('tests/fixtures/teamsuite-club-backup-minimal.json'));
        $parsed = app(TeamSuiteBackupParser::class)->parse($json);
        $parsed['clubs'][0]['usageStartsOn'] = '2027-01-01';
        $parsed['clubs'][0]['usageEndsOn'] = '2027-12-31';

        $club = app(TeamSuiteBackupRestoreService::class)->ensureClubFromPayload($parsed);

        $this->assertSame('2027-01-01', $club->usage_starts_on?->toDateString());
        $this->assertSame('2027-12-31', $club->usage_ends_on?->toDateString());
    }

    public function test_old_backup_without_usage_dates_does_not_clear_an_existing_period(): void
    {
        $club = $this->makeClub([
            'id' => 'club-legacy-001',
            'usage_starts_on' => '2027-01-01',
            'usage_ends_on' => '2027-12-31',
        ]);
        $json = file_get_contents(base_path('tests/fixtures/teamsuite-club-backup-minimal.json'));
        $parsed = app(TeamSuiteBackupParser::class)->parse($json);

        app(TeamSuiteBackupRestoreService::class)->ensureClubFromPayload($parsed);

        $club->refresh();
        $this->assertSame('2027-01-01', $club->usage_starts_on?->toDateString());
        $this->assertSame('2027-12-31', $club->usage_ends_on?->toDateString());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeClub(array $overrides = []): Club
    {
        return Club::query()->create(array_merge([
            'id' => (string) Str::uuid(),
            'name' => 'Usage Club',
            'slug' => 'usage-'.Str::random(6),
            'is_active' => true,
        ], $overrides));
    }

    private function makePlatformAdmin(): User
    {
        return User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'is_platform_admin' => true,
            'active_club_id' => null,
        ]);
    }

    private function makeClubAdmin(Club $club): User
    {
        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, [
            'role' => Roles::ADMIN,
            'permissions' => json_encode([]),
            'finance_own_entries_only' => false,
            'is_active' => true,
        ]);

        return $user;
    }
}
