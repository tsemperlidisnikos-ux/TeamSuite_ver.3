<?php

namespace Tests\Feature;

use App\Jobs\ClubBackupJob;
use App\Models\Club;
use App\Models\User;
use App\Services\Backup\BackupRetentionService;
use App\Services\Backup\ClubBackupProgress;
use App\Services\Backup\GoogleDriveBackupService;
use App\Services\Backup\PlatformBackupRun;
use App\Services\Backup\TeamSuiteClubExporter;
use App\Services\Platform\PlatformConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlatformBackupStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_backup_reports_that_it_started_and_then_completed(): void
    {
        Queue::fake([ClubBackupJob::class]);
        Storage::fake('local');
        $this->makeClub('Alpha Club');
        app(PlatformConfigService::class)->update([
            'backupSchedules' => [
                'perClub' => [
                    'keepLocal' => true,
                    'keepDrive' => false,
                ],
            ],
        ]);
        $admin = $this->makePlatformAdmin();

        $this->actingAs($admin)
            ->post(route('platform.backup.run'))
            ->assertRedirect()
            ->assertSessionHas('success', 'Το backup συλλόγων ξεκίνησε.');

        $this->assertSame('running', app(PlatformBackupRun::class)->current()['status']);
        Queue::assertPushed(ClubBackupJob::class);

        $this->actingAs($admin)
            ->get(route('platform.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Platform/Dashboard')
                ->where('platformConfig.backupRun.status', 'running')
                ->where('platformConfig.backupRun.message', 'Το backup συλλόγων είναι σε εξέλιξη.')
            );

        (new ClubBackupJob(uploadToDrive: false, requireDriveUpload: false))->handle(
            app(TeamSuiteClubExporter::class),
            app(GoogleDriveBackupService::class),
            app(ClubBackupProgress::class),
            app(BackupRetentionService::class),
        );

        $run = app(PlatformBackupRun::class)->current();
        $this->assertSame('completed', $run['status']);
        $this->assertSame(1, $run['clubCount']);
        $this->assertSame('Το backup συλλόγων ολοκληρώθηκε για 1 σύλλογο.', $run['message']);

        $this->actingAs($admin)
            ->get(route('platform.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Platform/Dashboard')
                ->where('platformConfig.backupRun.status', 'completed')
                ->where('platformConfig.backupRun.clubCount', 1)
                ->where('platformConfig.backupRun.message', 'Το backup συλλόγων ολοκληρώθηκε για 1 σύλλογο.')
            );
    }

    public function test_backup_status_shows_drive_failure_to_the_platform_admin(): void
    {
        Storage::fake('local');
        $this->makeClub('Alpha Club');
        app(PlatformConfigService::class)->update([
            'googleDriveBackup' => [
                'enabled' => true,
                'email' => 'drive@example.com',
                'rootFolderId' => 'root-folder',
                'refreshTokenEnc' => Crypt::encryptString('refresh-token'),
                'lastError' => 'Request had insufficient authentication scopes.',
            ],
        ]);
        app(PlatformBackupRun::class)->start(true);
        app(PlatformBackupRun::class)->finish(false, 'Request had insufficient authentication scopes.', 1, 0);
        $admin = $this->makePlatformAdmin();

        $this->actingAs($admin)
            ->get(route('platform.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Platform/Dashboard')
                ->where('platformBackupAlert.message', 'Google Drive: '.GoogleDriveBackupService::MISSING_DRIVE_SCOPE_MESSAGE)
                ->where('platformConfig.backupRun.status', 'failed')
                ->where('platformConfig.backupRun.message', 'Το backup συλλόγων απέτυχε. '.GoogleDriveBackupService::MISSING_DRIVE_SCOPE_MESSAGE)
                ->where('platformConfig.googleDriveBackup.lastError', GoogleDriveBackupService::MISSING_DRIVE_SCOPE_MESSAGE)
            );
    }

    public function test_club_admin_does_not_receive_the_platform_backup_alert(): void
    {
        $club = $this->makeClub('Club Admin Club');
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, [
            'role' => 'admin',
            'is_active' => true,
        ]);
        app(PlatformConfigService::class)->update([
            'googleDriveBackup' => [
                'lastError' => 'Request had insufficient authentication scopes.',
            ],
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('platformBackupAlert', null)
            );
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

    private function makeClub(string $name): Club
    {
        return Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::random(4),
            'is_active' => true,
        ]);
    }
}
