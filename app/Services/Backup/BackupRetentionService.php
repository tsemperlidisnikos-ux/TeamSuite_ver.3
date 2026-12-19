<?php

namespace App\Services\Backup;

use App\Models\ClubBackup;
use App\Services\Platform\PlatformConfigService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class BackupRetentionService
{
    public function __construct(
        private readonly PlatformConfigService $config,
        private readonly GoogleDriveBackupService $drive,
    ) {}

    public function pruneIfDue(): void
    {
        $schedules = $this->config->get()['backupSchedules'] ?? $this->config->defaultBackupSchedules();
        $today = now()->toDateString();
        if (($schedules['lastRetentionOn'] ?? null) === $today) {
            return;
        }

        $this->prune();

        $schedules = $this->config->get()['backupSchedules'] ?? $schedules;
        $schedules['lastRetentionOn'] = $today;
        $this->config->update(['backupSchedules' => $schedules]);
    }

    public function prune(): void
    {
        $schedules = $this->config->get()['backupSchedules'] ?? $this->config->defaultBackupSchedules();
        $days = max(1, (int) ($schedules['retentionDays'] ?? 30));
        $cutoff = CarbonImmutable::now((string) config('app.timezone'))->subDays($days);

        $this->pruneLocalFiles($cutoff);
        $this->pruneDatabaseRows($cutoff);

        if (! $this->drive->publicStatus()['connected']) {
            return;
        }

        try {
            $this->drive->deleteExpiredBackups($cutoff);
        } catch (\Throwable $e) {
            report($e);
            Log::error('Backup retention on Google Drive failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function pruneLocalFiles(CarbonImmutable $cutoff): void
    {
        foreach (Storage::disk('local')->allFiles('backups') as $path) {
            if (! str_ends_with($path, '.json')) {
                continue;
            }
            $stampedAt = $this->timestampFromName(basename($path));
            if ($stampedAt !== null && $stampedAt->lt($cutoff)) {
                Storage::disk('local')->delete($path);
            }
        }
    }

    private function pruneDatabaseRows(CarbonImmutable $cutoff): void
    {
        ClubBackup::query()
            ->whereNotNull('exported_at')
            ->where('exported_at', '<', $cutoff)
            ->each(function (ClubBackup $backup) {
                $path = (string) $backup->storage_path;
                if ($path !== '' && Storage::disk('local')->exists($path)) {
                    Storage::disk('local')->delete($path);
                }
                $backup->delete();
            });
    }

    private function timestampFromName(string $name): ?CarbonImmutable
    {
        if (! preg_match('/(\d{4}-\d{2}-\d{2})_(\d{2})-(\d{2})\.json$/', $name, $parts)) {
            return null;
        }

        return CarbonImmutable::createFromFormat(
            'Y-m-d H:i',
            $parts[1].' '.$parts[2].':'.$parts[3],
            (string) config('app.timezone'),
        ) ?: null;
    }
}
