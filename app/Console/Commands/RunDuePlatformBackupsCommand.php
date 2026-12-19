<?php

namespace App\Console\Commands;

use App\Jobs\ClubBackupJob;
use App\Jobs\FullAppBackupJob;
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
    ): int {
        $backupSchedules = $config->get()['backupSchedules'] ?? $config->defaultBackupSchedules();

        foreach ($schedules->dueScheduleKeys() as $key) {
            $rule = is_array($backupSchedules[$key] ?? null) ? $backupSchedules[$key] : [];
            $mode = is_string($rule['mode'] ?? null) ? $rule['mode'] : 'download';
            $uploadToDrive = in_array($mode, ['cloud', 'both'], true);

            if ($key === 'perClub') {
                $clubIds = is_array($backupSchedules['clubIds'] ?? null) ? $backupSchedules['clubIds'] : [];
                ClubBackupJob::dispatch(
                    clubIds: $clubIds === [] ? null : array_values($clubIds),
                    uploadToDrive: $uploadToDrive,
                    requireDriveUpload: $uploadToDrive,
                );
            } else {
                FullAppBackupJob::dispatch(
                    uploadToDrive: $uploadToDrive,
                    requireDriveUpload: $uploadToDrive,
                );
            }

            $schedules->markRan($key);
            $this->info('Queued '.$key.' backup.');
        }

        return self::SUCCESS;
    }
}
