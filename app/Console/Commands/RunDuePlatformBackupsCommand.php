<?php

namespace App\Console\Commands;

use App\Jobs\ClubBackupJob;
use App\Jobs\FullAppBackupJob;
use App\Services\Backup\BackupRetentionService;
use App\Services\Backup\PlatformBackupRun;
use App\Services\Backup\PlatformBackupScheduleService;
use App\Services\Platform\PlatformConfigService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('platform:run-due-backups')]
#[Description('Run platform backup schedules that are due at the saved local time.')]
class RunDuePlatformBackupsCommand extends Command
{
    public function handle(
        PlatformBackupScheduleService $schedules,
        PlatformConfigService $config,
        BackupRetentionService $retention,
        PlatformBackupRun $backupRun,
    ): int {
        $backupSchedules = $config->get()['backupSchedules'] ?? $config->defaultBackupSchedules();

        foreach ($schedules->dueScheduleKeys() as $key) {
            $rule = is_array($backupSchedules[$key] ?? null) ? $backupSchedules[$key] : [];
            $keepDrive = (bool) ($rule['keepDrive'] ?? false);
            $keepLocal = (bool) ($rule['keepLocal'] ?? true);

            if ($key === 'perClub') {
                $clubIds = is_array($backupSchedules['clubIds'] ?? null) ? $backupSchedules['clubIds'] : [];
                $backupRun->start($keepDrive);
                ClubBackupJob::dispatch(
                    clubIds: $clubIds === [] ? null : array_values($clubIds),
                    uploadToDrive: $keepDrive,
                    requireDriveUpload: $keepDrive,
                    keepLocal: $keepLocal,
                );
            } else {
                FullAppBackupJob::dispatch(
                    uploadToDrive: $keepDrive,
                    requireDriveUpload: $keepDrive,
                    keepLocal: $keepLocal,
                );
            }

            $schedules->markRan($key);
            $this->info('Queued '.$key.' backup.');
        }

        $retention->pruneIfDue();

        return self::SUCCESS;
    }
}
