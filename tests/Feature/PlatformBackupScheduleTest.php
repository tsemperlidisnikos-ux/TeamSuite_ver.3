<?php

namespace Tests\Feature;

use App\Jobs\ClubBackupJob;
use App\Jobs\FullAppBackupJob;
use App\Models\Athlete;
use App\Models\Club;
use App\Services\Backup\ClubBackupProgress;
use App\Services\Backup\GoogleDriveBackupService;
use App\Services\Backup\TeamSuiteClubExporter;
use App\Services\Platform\PlatformConfigService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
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
            return $job->uploadToDrive && $job->requireDriveUpload && $job->clubIds === null;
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
            return ! $job->uploadToDrive && ! $job->requireDriveUpload;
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
        );

        $drive = app(PlatformConfigService::class)->get()['googleDriveBackup'];
        $this->assertSame('Το ανέβασμα στο Google Drive δεν είναι ενεργό.', $drive['lastError']);
        Http::assertNothingSent();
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
