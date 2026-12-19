<?php

namespace App\Jobs;

use App\Models\ClubBackup;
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
    ) {}

    public function handle(
        TeamSuitePlatformExporter $exporter,
        GoogleDriveBackupService $drive,
        ClubBackupProgress $progress,
    ): void {
        $progress->startAll();

        try {
            $exporter->prepareLongRunningExport();
            $payload = $exporter->export();
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $exportedAt = now();
            $filename = 'backups/platform/'.$exportedAt->format('Y-m-d_H-i').'.json';
            Storage::disk('local')->put($filename, is_string($json) ? $json : '{}');

            ClubBackup::query()->create([
                'id' => (string) Str::uuid(),
                'club_id' => null,
                'scope' => 'platform',
                'source' => 'scheduled',
                'storage_path' => $filename,
                'exported_at' => $exportedAt,
                'status' => 'exported',
            ]);

            if (! $this->uploadToDrive || ! is_string($json) || $json === '') {
                return;
            }

            $status = $drive->publicStatus();
            $error = null;
            if (! $status['connected']) {
                $error = $this->requireDriveUpload ? 'Το Google Drive δεν είναι συνδεδεμένο.' : null;
            } elseif (! $status['enabled']) {
                $error = $this->requireDriveUpload ? 'Το ανέβασμα στο Google Drive δεν είναι ενεργό.' : null;
            } else {
                try {
                    $drive->uploadPlatformJson($json, $exportedAt);
                } catch (\Throwable $e) {
                    $error = $e->getMessage();
                    report($e);
                    Log::error('Scheduled full app Google Drive backup failed', [
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            if ($status['connected'] && ($status['enabled'] || $this->requireDriveUpload)) {
                $drive->recordUploadResult($error === null && $status['enabled'] ? ['platform'] : [], $error);
            }
        } finally {
            $progress->finishAll();
        }
    }

    public function failed(?\Throwable $exception): void
    {
        app(ClubBackupProgress::class)->finishAll();
    }
}
