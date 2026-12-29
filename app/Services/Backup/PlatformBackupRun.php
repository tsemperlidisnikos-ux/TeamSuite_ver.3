<?php

namespace App\Services\Backup;

use App\Services\Platform\PlatformConfigService;

class PlatformBackupRun
{
    public function __construct(
        private readonly PlatformConfigService $config,
        private readonly GoogleDriveBackupService $drive,
    ) {}

    public function start(bool $driveRequired): void
    {
        $this->store([
            'status' => 'running',
            'startedAt' => now()->toIso8601String(),
            'finishedAt' => null,
            'clubCount' => 0,
            'driveUploaded' => 0,
            'driveRequired' => $driveRequired,
            'error' => null,
        ]);
    }

    public function finish(bool $ok, ?string $error, int $clubCount, int $driveUploaded): void
    {
        $current = $this->current();

        $this->store([
            'status' => $ok ? 'completed' : 'failed',
            'startedAt' => $current['startedAt'] ?? now()->toIso8601String(),
            'finishedAt' => now()->toIso8601String(),
            'clubCount' => $clubCount,
            'driveUploaded' => $driveUploaded,
            'driveRequired' => (bool) ($current['driveRequired'] ?? false),
            'error' => $ok ? null : $this->drive->friendlyError($error),
        ]);
    }

    /**
     * @return array{
     *     status: string,
     *     startedAt: ?string,
     *     finishedAt: ?string,
     *     clubCount: int,
     *     driveUploaded: int,
     *     driveRequired: bool,
     *     error: ?string,
     *     message: ?string
     * }
     */
    public function current(): array
    {
        $stored = $this->config->get()['backupRun'] ?? [];
        $run = $this->config->sanitizeBackupRun(is_array($stored) ? $stored : null);
        $run['message'] = $this->message($run);

        return $run;
    }

    /**
     * @param  array<string, mixed>  $run
     */
    private function message(array $run): ?string
    {
        return match ($run['status'] ?? 'idle') {
            'running' => 'Το backup συλλόγων είναι σε εξέλιξη.',
            'completed' => $this->completedMessage($run),
            'failed' => 'Το backup συλλόγων απέτυχε.'.(
                filled($run['error'] ?? null) ? ' '.$run['error'] : ''
            ),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $run
     */
    private function completedMessage(array $run): string
    {
        $count = (int) ($run['clubCount'] ?? 0);
        $message = $count === 1
            ? 'Το backup συλλόγων ολοκληρώθηκε για 1 σύλλογο.'
            : 'Το backup συλλόγων ολοκληρώθηκε για '.$count.' συλλόγους.';
        if (! empty($run['driveRequired'])) {
            $uploaded = (int) ($run['driveUploaded'] ?? 0);
            $message .= $uploaded === 1
                ? ' Ανέβηκε 1 αντίγραφο στο Google Drive.'
                : ' Ανέβηκαν '.$uploaded.' αντίγραφα στο Google Drive.';
        }

        return $message;
    }

    /**
     * @param  array<string, mixed>  $run
     */
    private function store(array $run): void
    {
        $this->config->update(['backupRun' => $run]);
    }
}
