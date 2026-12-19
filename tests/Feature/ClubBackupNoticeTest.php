<?php

namespace Tests\Feature;

use App\Jobs\ClubBackupJob;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\User;
use App\Services\Backup\BackupRetentionService;
use App\Services\Backup\ClubBackupProgress;
use App\Services\Backup\GoogleDriveBackupService;
use App\Services\Backup\TeamSuiteClubExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClubBackupNoticeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_backup_status(): void
    {
        $this->get(route('club-backup.status'))
            ->assertRedirect(route('login'));
    }

    public function test_club_user_sees_inactive_backup_notice_on_dashboard(): void
    {
        ['user' => $user] = $this->seedClubUser('admin');

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('clubBackupNotice.active', false)
                ->where('clubBackupNotice.message', ClubBackupProgress::MESSAGE)
            );
    }

    public function test_status_is_active_for_club_users_while_full_backup_runs(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedClubUser('admin');
        app(ClubBackupProgress::class)->startAll();

        $this->actingAs($user)
            ->getJson(route('club-backup.status'))
            ->assertOk()
            ->assertJsonPath('active', true)
            ->assertJsonPath('message', ClubBackupProgress::MESSAGE);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('clubBackupNotice.active', true)
            );

        $this->assertTrue(app(ClubBackupProgress::class)->isActiveFor($club->id));
    }

    public function test_club_backup_notice_does_not_appear_for_another_club(): void
    {
        ['club' => $clubA] = $this->seedClubUser('admin');
        ['user' => $userB] = $this->seedClubUser('admin');

        app(ClubBackupProgress::class)->startClub($clubA->id);

        $this->actingAs($userB)
            ->getJson(route('club-backup.status'))
            ->assertOk()
            ->assertJsonPath('active', false);
    }

    public function test_parent_portal_receives_active_backup_notice(): void
    {
        ['user' => $user] = $this->seedClubUser('parent');
        app(ClubBackupProgress::class)->startAll();

        $this->actingAs($user)
            ->get(route('portal.parent'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portals/ParentHome')
                ->where('clubBackupNotice.active', true)
                ->where('clubBackupNotice.message', ClubBackupProgress::MESSAGE)
            );
    }

    public function test_queued_platform_backup_marks_notice_until_job_finishes(): void
    {
        Queue::fake([ClubBackupJob::class]);
        ['user' => $clubUser] = $this->seedClubUser('admin');
        $admin = $this->makePlatformAdmin();

        $this->actingAs($admin)
            ->post(route('platform.backup.run'))
            ->assertRedirect();

        Queue::assertPushed(ClubBackupJob::class);

        $this->actingAs($clubUser)
            ->getJson(route('club-backup.status'))
            ->assertOk()
            ->assertJsonPath('active', true);

        Storage::fake('local');
        (new ClubBackupJob)->handle(
            app(TeamSuiteClubExporter::class),
            app(GoogleDriveBackupService::class),
            app(ClubBackupProgress::class),
            app(BackupRetentionService::class),
        );

        $this->actingAs($clubUser)
            ->getJson(route('club-backup.status'))
            ->assertOk()
            ->assertJsonPath('active', false);
    }

    public function test_scheduled_job_clears_backup_notice_after_export(): void
    {
        Storage::fake('local');
        ['club' => $club, 'user' => $user] = $this->seedClubUser('admin');
        Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Μαρία',
            'last_name' => 'Ιωάννου',
            'status' => 'active',
        ]);

        (new ClubBackupJob)->handle(
            app(TeamSuiteClubExporter::class),
            app(GoogleDriveBackupService::class),
            app(ClubBackupProgress::class),
            app(BackupRetentionService::class),
        );

        $this->actingAs($user)
            ->getJson(route('club-backup.status'))
            ->assertOk()
            ->assertJsonPath('active', false);
    }

    public function test_failed_backup_job_clears_notice(): void
    {
        ['user' => $user] = $this->seedClubUser('admin');
        app(ClubBackupProgress::class)->startAll();

        (new ClubBackupJob)->failed(new \RuntimeException('backup failed'));

        $this->actingAs($user)
            ->getJson(route('club-backup.status'))
            ->assertOk()
            ->assertJsonPath('active', false);
    }

    public function test_club_json_download_clears_notice_after_export(): void
    {
        ['user' => $user] = $this->seedClubUser('admin');

        $this->actingAs($user)
            ->get(route('admin.settings.backup.download'))
            ->assertOk();

        $this->actingAs($user)
            ->getJson(route('club-backup.status'))
            ->assertOk()
            ->assertJsonPath('active', false);
    }

    /**
     * @return array{club: Club, user: User}
     */
    private function seedClubUser(string $role): array
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Notice Club',
            'slug' => 'notice-'.Str::random(6),
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, ['role' => $role, 'is_active' => true]);

        return compact('club', 'user');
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
}
