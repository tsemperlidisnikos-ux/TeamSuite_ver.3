<?php

namespace App\Jobs;

use App\Models\ClubBackup;
use App\Services\Backup\BackupRetentionService;
use App\Services\Backup\ClubBackupProgress;
use App\Services\Backup\GoogleDriveBackupService;
use App\Services\Backup\TeamSuitePlatformExporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FullAppBackupJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1200;

    public function __construct(
        public bool $uploadToDrive = false,
        public bool $requireDriveUpload = false,
        public bool $keepLocal = true,
    ) {}

    public function handle(
        TeamSuitePlatformExporter $exporter,
        GoogleDriveBackupService $drive,
        ClubBackupProgress $progress,
        BackupRetentionService $retention,
    ): void {
        $progress->startAll();

        try {
            $exporter->prepareLongRunningExport();
            $payload = $exporter->export();
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $exportedAt = now();
            $filename = 'backups/platform/'.$exportedAt->format('Y-m-d_H-i').'.json';
            Storage::disk('local')->put($filename, is_string($json) ? $json : '{}');

            $backup = ClubBackup::query()->create([
                'id' => (string) Str::uuid(),
                'club_id' => null,
                'scope' => 'platform',
                'source' => 'scheduled',
                'storage_path' => $filename,
                'exported_at' => $exportedAt,
                'status' => 'exported',
            ]);

            if (! $this->uploadToDrive || ! is_string($json) || $json === '') {
                $retention->prune();

                return;
            }

            $status = $drive->publicStatus();
            $error = null;
            $uploaded = false;
            if (! $status['connected']) {
                $error = $this->requireDriveUpload ? 'Το Google Drive δεν είναι συνδεδεμένο.' : null;
            } elseif (! $status['enabled']) {
                $error = $this->requireDriveUpload ? 'Το ανέβασμα στο Google Drive δεν είναι ενεργό.' : null;
            } else {
                try {
                    $drive->uploadPlatformJson($json, $exportedAt);
                    $uploaded = true;
                } catch (\Throwable $e) {
                    $error = $e->getMessage();
                    report($e);
                    Log::error('Scheduled full app Google Drive backup failed', [
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            if (! $this->keepLocal && $uploaded) {
                Storage::disk('local')->delete($filename);
                $backup->update(['storage_path' => null]);
            }

            if ($status['connected'] && ($status['enabled'] || $this->requireDriveUpload)) {
                $drive->recordUploadResult($uploaded ? ['platform'] : [], $error);
            }

            $retention->prune();
        } finally {
            $progress->finishAll();
        }
    }

    public function failed(?\Throwable $exception): void
    {
        app(ClubBackupProgress::class)->finishAll();
    }
}
