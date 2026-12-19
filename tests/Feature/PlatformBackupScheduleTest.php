<?php

namespace Tests\Feature;

use App\Jobs\ClubBackupJob;
use App\Jobs\FullAppBackupJob;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\ClubBackup;
use App\Models\User;
use App\Services\Backup\BackupRetentionService;
use App\Services\Backup\ClubBackupProgress;
use App\Services\Backup\GoogleDriveBackupService;
use App\Services\Backup\TeamSuiteClubExporter;
use App\Services\Platform\PlatformConfigService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PlatformBackupScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_per_club_cloud_backup_is_queued_at_the_saved_time(): void
    {
        Queue::fake([ClubBackupJob::class, FullAppBackupJob::class]);
        $this->travelTo(CarbonImmutable::parse('2026-12-20 01:02:00', 'Europe/Athens'));
        $this->saveSchedules([
            'perClub' => $this->rule([
                'enabled' => true,
                'timeLocal' => '01:02',
                'mode' => 'cloud',
            ]),
        ]);

        $this->artisan('platform:run-due-backups')->assertSuccessful();

        Queue::assertPushed(ClubBackupJob::class, function (ClubBackupJob $job): bool {
            return $job->uploadToDrive && $job->requireDriveUpload && $job->keepLocal && $job->clubIds === null;
        });
        Queue::assertNotPushed(FullAppBackupJob::class);
        $this->assertNotNull(app(PlatformConfigService::class)->get()['backupSchedules']['perClub']['lastRunAt']);
    }

    public function test_per_club_backup_waits_until_the_saved_time_after_the_previous_slot_ran(): void
    {
        Queue::fake([ClubBackupJob::class, FullAppBackupJob::class]);
        $this->travelTo(CarbonImmutable::parse('2026-12-20 01:01:00', 'Europe/Athens'));
        $this->saveSchedules([
            'perClub' => $this->rule([
                'enabled' => true,
                'timeLocal' => '01:02',
                'mode' => 'cloud',
                'lastRunAt' => '2026-12-19T01:02:30+02:00',
            ]),
        ]);

        $this->artisan('platform:run-due-backups')->assertSuccessful();

        Queue::assertNotPushed(ClubBackupJob::class);
    }

    public function test_due_backup_is_not_queued_again_on_the_same_day(): void
    {
        Queue::fake([ClubBackupJob::class, FullAppBackupJob::class]);
        $this->travelTo(CarbonImmutable::parse('2026-12-20 01:02:00', 'Europe/Athens'));
        $this->saveSchedules([
            'perClub' => $this->rule([
                'enabled' => true,
                'timeLocal' => '01:02',
                'mode' => 'cloud',
            ]),
        ]);

        $this->artisan('platform:run-due-backups')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 01:03:00', 'Europe/Athens'));
        $this->artisan('platform:run-due-backups')->assertSuccessful();

        Queue::assertPushed(ClubBackupJob::class, 1);
    }

    public function test_download_mode_queues_club_backup_without_drive_upload(): void
    {
        Queue::fake([ClubBackupJob::class, FullAppBackupJob::class]);
        $this->travelTo(CarbonImmutable::parse('2026-12-20 01:02:00', 'Europe/Athens'));
        $this->saveSchedules([
            'perClub' => $this->rule([
                'enabled' => true,
                'timeLocal' => '01:02',
                'mode' => 'download',
            ]),
        ]);

        $this->artisan('platform:run-due-backups')->assertSuccessful();

        Queue::assertPushed(ClubBackupJob::class, function (ClubBackupJob $job): bool {
            return ! $job->uploadToDrive && ! $job->requireDriveUpload && $job->keepLocal;
        });
    }

    public function test_disabled_per_club_schedule_does_not_queue_a_backup(): void
    {
        Queue::fake([ClubBackupJob::class, FullAppBackupJob::class]);
        $this->travelTo(CarbonImmutable::parse('2026-12-20 02:00:00', 'Europe/Athens'));
        $this->saveSchedules([
            'perClub' => $this->rule([
                'enabled' => false,
                'timeLocal' => '02:00',
                'mode' => 'cloud',
            ]),
        ]);

        $this->artisan('platform:run-due-backups')->assertSuccessful();

        Queue::assertNotPushed(ClubBackupJob::class);
        Queue::assertNotPushed(FullAppBackupJob::class);
    }

    public function test_full_app_schedule_queues_platform_backup_at_the_saved_time(): void
    {
        Queue::fake([ClubBackupJob::class, FullAppBackupJob::class]);
        $this->travelTo(CarbonImmutable::parse('2026-12-20 03:15:00', 'Europe/Athens'));
        $this->saveSchedules([
            'fullApp' => $this->rule([
                'enabled' => true,
                'timeLocal' => '03:15',
                'mode' => 'both',
            ]),
            'perClub' => $this->rule([
                'enabled' => false,
                'timeLocal' => '02:00',
                'mode' => 'cloud',
            ]),
        ]);

        $this->artisan('platform:run-due-backups')->assertSuccessful();

        Queue::assertPushed(FullAppBackupJob::class, function (FullAppBackupJob $job): bool {
            return $job->uploadToDrive && $job->requireDriveUpload;
        });
        Queue::assertNotPushed(ClubBackupJob::class);
    }

    public function test_cloud_club_backup_records_an_error_when_drive_upload_is_disabled(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        Storage::fake('local');
        $club = $this->makeClub('Alpha Club');
        Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Μαρία',
            'last_name' => 'Ιωάννου',
            'status' => 'active',
        ]);
        app(PlatformConfigService::class)->update([
            'googleDriveBackup' => [
                'enabled' => false,
                'email' => 'drive@example.com',
                'rootFolderId' => 'root-folder',
                'refreshTokenEnc' => Crypt::encryptString('refresh-token'),
            ],
        ]);

        (new ClubBackupJob(uploadToDrive: true, requireDriveUpload: true))->handle(
            app(TeamSuiteClubExporter::class),
            app(GoogleDriveBackupService::class),
            app(ClubBackupProgress::class),
            app(BackupRetentionService::class),
        );

        $drive = app(PlatformConfigService::class)->get()['googleDriveBackup'];
        $this->assertSame('Το ανέβασμα στο Google Drive δεν είναι ενεργό.', $drive['lastError']);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'googleapis.com/upload/drive/v3/files'));
    }

    public function test_platform_admin_can_save_backup_destinations_and_retention_days(): void
    {
        $admin = $this->makePlatformAdmin();

        $this->actingAs($admin)
            ->post(route('platform.backup.schedule'), [
                'backupSchedules' => [
                    'fullApp' => $this->rule(['keepLocal' => true, 'keepDrive' => false]),
                    'perClub' => $this->rule([
                        'enabled' => true,
                        'timeLocal' => '03:00',
                        'keepLocal' => true,
                        'keepDrive' => true,
                    ]),
                    'clubIds' => [],
                    'retentionDays' => 14,
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $schedules = app(PlatformConfigService::class)->get()['backupSchedules'];
        $this->assertTrue($schedules['perClub']['enabled']);
        $this->assertSame('03:00', $schedules['perClub']['timeLocal']);
        $this->assertTrue($schedules['perClub']['keepLocal']);
        $this->assertTrue($schedules['perClub']['keepDrive']);
        $this->assertFalse($schedules['fullApp']['keepDrive']);
        $this->assertSame(14, $schedules['retentionDays']);
    }

    public function test_backup_schedule_rejects_empty_destination_and_invalid_retention(): void
    {
        $admin = $this->makePlatformAdmin();

        $this->actingAs($admin)
            ->from(route('platform.dashboard'))
            ->post(route('platform.backup.schedule'), [
                'backupSchedules' => [
                    'perClub' => $this->rule([
                        'enabled' => true,
                        'keepLocal' => false,
                        'keepDrive' => false,
                    ]),
                    'retentionDays' => 14,
                ],
            ])
            ->assertRedirect(route('platform.dashboard'))
            ->assertSessionHasErrors('backupSchedules');

        $this->actingAs($admin)
            ->post(route('platform.backup.schedule'), [
                'backupSchedules' => [
                    'perClub' => $this->rule(['enabled' => true, 'keepLocal' => true, 'keepDrive' => true]),
                    'retentionDays' => 0,
                ],
            ])
            ->assertSessionHasErrors('backupSchedules.retentionDays');
    }

    public function test_club_admin_cannot_save_platform_backup_schedule(): void
    {
        $club = $this->makeClub('Alpha Club');
        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'is_platform_admin' => false,
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, ['role' => 'admin', 'is_active' => true]);

        $this->actingAs($user)
            ->post(route('platform.backup.schedule'), [
                'backupSchedules' => [
                    'retentionDays' => 7,
                ],
            ])
            ->assertForbidden();
    }

    public function test_retention_deletes_local_backups_older_than_the_saved_days(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 04:00:00', 'Europe/Athens'));
        Storage::fake('local');
        $club = $this->makeClub('Alpha Club');
        Storage::disk('local')->put('backups/'.$club->slug.'/2026-12-01_02-00.json', '{"old":true}');
        Storage::disk('local')->put('backups/'.$club->slug.'/2026-12-19_02-00.json', '{"new":true}');
        ClubBackup::query()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'scope' => 'club',
            'source' => 'scheduled',
            'storage_path' => 'backups/'.$club->slug.'/2026-12-01_02-00.json',
            'exported_at' => '2026-12-01 02:00:00',
            'status' => 'exported',
        ]);
        app(PlatformConfigService::class)->update([
            'backupSchedules' => [
                'retentionDays' => 7,
            ],
        ]);

        app(BackupRetentionService::class)->prune();

        Storage::disk('local')->assertMissing('backups/'.$club->slug.'/2026-12-01_02-00.json');
        Storage::disk('local')->assertExists('backups/'.$club->slug.'/2026-12-19_02-00.json');
        $this->assertSame(0, ClubBackup::query()->where('club_id', $club->id)->count());
    }

    public function test_drive_only_club_backup_removes_the_local_copy_after_upload(): void
    {
        config([
            'services.google_drive.client_id' => 'drive-client',
            'services.google_drive.client_secret' => 'drive-secret',
        ]);
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $url = $request->url();
            if ($url === 'https://oauth2.googleapis.com/token') {
                return Http::response(['access_token' => 'access-token']);
            }
            if (str_starts_with($url, 'https://www.googleapis.com/drive/v3/files') && $request->method() === 'GET') {
                return Http::response(['files' => []]);
            }
            if ($url === 'https://www.googleapis.com/drive/v3/files' && $request->method() === 'POST') {
                return Http::response(['id' => 'club-folder']);
            }
            if (str_contains($url, 'googleapis.com/upload/drive/v3/files')) {
                return Http::response(['id' => 'file-1']);
            }

            return Http::response(['error' => 'unexpected '.$url], 500);
        });
        Storage::fake('local');
        $club = $this->makeClub('Alpha Club');
        Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Μαρία',
            'last_name' => 'Ιωάννου',
            'status' => 'active',
        ]);
        app(PlatformConfigService::class)->update([
            'googleDriveBackup' => [
                'enabled' => true,
                'email' => 'drive@example.com',
                'rootFolderId' => 'root-folder',
                'refreshTokenEnc' => Crypt::encryptString('refresh-token'),
            ],
        ]);

        (new ClubBackupJob(uploadToDrive: true, requireDriveUpload: true, keepLocal: false))->handle(
            app(TeamSuiteClubExporter::class),
            app(GoogleDriveBackupService::class),
            app(ClubBackupProgress::class),
            app(BackupRetentionService::class),
        );

        $this->assertSame([], Storage::disk('local')->files('backups/'.$club->slug));
        $this->assertNull(ClubBackup::query()->where('club_id', $club->id)->value('storage_path'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'googleapis.com/upload/drive/v3/files'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function rule(array $overrides): array
    {
        return array_merge([
            'enabled' => false,
            'frequency' => 'daily',
            'timeLocal' => '02:00',
            'dayOfWeek' => 1,
            'dayOfMonth' => 1,
            'mode' => 'download',
            'lastRunAt' => null,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $schedules
     */
    private function saveSchedules(array $schedules): void
    {
        app(PlatformConfigService::class)->update([
            'backupSchedules' => array_merge([
                'fullApp' => $this->rule(['enabled' => false]),
                'perClub' => $this->rule(['enabled' => false, 'mode' => 'cloud']),
                'clubIds' => [],
            ], $schedules),
        ]);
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
