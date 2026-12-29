<?php

namespace App\Jobs;

use App\Models\Club;
use App\Models\ClubBackup;
use App\Services\Backup\BackupRetentionService;
use App\Services\Backup\ClubBackupProgress;
use App\Services\Backup\GoogleDriveBackupService;
use App\Services\Backup\PlatformBackupRun;
use App\Services\Backup\TeamSuiteClubExporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ClubBackupJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1200;

    /**
     * @param  list<string>|null  $clubIds
     */
    public function __construct(
        public ?array $clubIds = null,
        public bool $uploadToDrive = true,
        public bool $requireDriveUpload = false,
        public bool $keepLocal = true,
    ) {}

    public function handle(
        TeamSuiteClubExporter $exporter,
        GoogleDriveBackupService $drive,
        ClubBackupProgress $progress,
        BackupRetentionService $retention,
    ): void {
        $progress->startAll();
        $run = app(PlatformBackupRun::class);
        if (($run->current()['status'] ?? '') !== 'running') {
            $run->start($this->uploadToDrive && $this->requireDriveUpload);
        }
        $uploaded = [];
        $driveError = null;
        $clubCount = 0;

        try {
            $clubs = Club::query()->where('is_active', true);
            if (is_array($this->clubIds)) {
                $clubs->whereIn('id', $this->clubIds);
            }

            $clubs->each(function (Club $club) use ($exporter, $drive, &$uploaded, &$driveError, &$clubCount) {
                try {
                    $payload = $exporter->export($club);
                    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
                    $filename = 'backups/'.$club->slug.'/'.now()->format('Y-m-d_H-i').'.json';
                    Storage::disk('local')->put($filename, $json);

                    $backup = ClubBackup::query()->create([
                        'id' => (string) Str::uuid(),
                        'club_id' => $club->id,
                        'scope' => 'club',
                        'source' => 'scheduled',
                        'storage_path' => $filename,
                        'exported_at' => now(),
                        'source_club_id' => $club->id,
                        'status' => 'exported',
                        'dry_run_counts' => [
                            'students' => count($payload['appData']['students'] ?? []),
                            'classes' => count($payload['appData']['classes'] ?? []),
                            'announcements' => count($payload['appData']['announcements'] ?? []),
                            'transactions' => count($payload['appData']['transactions'] ?? []),
                        ],
                    ]);
                    $clubCount++;

                    $uploadedThisClub = false;
                    if ($this->uploadToDrive && $drive->shouldUploadClub((string) $club->id) && is_string($json) && $json !== '') {
                        try {
                            $drive->uploadClubJson($club, $json, now());
                            $uploaded[] = (string) $club->id;
                            $uploadedThisClub = true;
                        } catch (\Throwable $e) {
                            $driveError = $e->getMessage();
                            report($e);
                            Log::error('Scheduled Google Drive backup failed', [
                                'club_id' => $club->id,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }

                    if (! $this->keepLocal && $uploadedThisClub) {
                        Storage::disk('local')->delete($filename);
                        $backup->update(['storage_path' => null]);
                    }
                } catch (\Throwable $e) {
                    report($e);
                    Log::error('Scheduled club backup failed', [
                        'club_id' => $club->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            });

            $status = $drive->publicStatus();
            if ($this->requireDriveUpload && $this->uploadToDrive) {
                if (! $status['connected']) {
                    $driveError = 'Το Google Drive δεν είναι συνδεδεμένο.';
                } elseif (! $status['enabled']) {
                    $driveError = 'Το ανέβασμα στο Google Drive δεν είναι ενεργό.';
                }
            }

            if ($status['connected'] && ($status['enabled'] || ($this->requireDriveUpload && $this->uploadToDrive))) {
                $drive->recordUploadResult($uploaded, $driveError);
            }

            $retention->prune();
            $run->finish(
                $driveError === null || ! $this->uploadToDrive,
                $driveError,
                $clubCount,
                count($uploaded),
            );
        } catch (\Throwable $e) {
            $run->finish(false, $e->getMessage(), $clubCount, count($uploaded));

            throw $e;
        } finally {
            $progress->finishAll();
        }
    }

    public function failed(?\Throwable $exception): void
    {
        app(ClubBackupProgress::class)->finishAll();
        app(PlatformBackupRun::class)->finish(
            false,
            $exception?->getMessage() ?: 'Το backup συλλόγων απέτυχε.',
            0,
            0,
        );
    }
}
