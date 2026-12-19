<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Jobs\ClubBackupJob;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\ClubBackup;
use App\Models\User;
use App\Services\Backup\ClubBackupProgress;
use App\Services\Backup\GoogleDriveBackupService;
use App\Services\Backup\TeamSuitePlatformExporter;
use App\Services\Platform\PlatformConfigService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PlatformBackupController extends Controller
{
    /**
     * Full platform JSON backup (all clubs + platformConfig). Platform admins only.
     */
    public function download(Request $request, TeamSuitePlatformExporter $exporter, ClubBackupProgress $progress): StreamedResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        $progress->startAll();
        try {
            $exporter->prepareLongRunningExport();
            $payload = $exporter->export();
        } finally {
            $progress->finishAll();
        }
        $filename = 'teamsuite-platform-'.now()->format('Y-m-d_H-i').'.json';

        return response()->streamDownload(function () use ($payload) {
            echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        }, $filename, [
            'Content-Type' => 'application/json; charset=UTF-8',
        ]);
    }

    public function updateSchedule(Request $request, PlatformConfigService $config): RedirectResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        $data = $request->validate([
            'backupSchedules' => ['required', 'array'],
            'backupSchedules.fullApp' => ['sometimes', 'array'],
            'backupSchedules.perClub' => ['sometimes', 'array'],
            'backupSchedules.clubIds' => ['sometimes', 'array'],
            'backupSchedules.clubIds.*' => ['string'],
        ]);

        $config->update(['backupSchedules' => $data['backupSchedules']]);

        return back()->with('success', 'Το πρόγραμμα backup αποθηκεύτηκε.');
    }

    public function updateGoogleDrive(Request $request, GoogleDriveBackupService $drive): RedirectResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'rootFolderId' => ['sometimes', 'nullable', 'string', 'max:255'],
            'excludeClubIds' => ['sometimes', 'array'],
            'excludeClubIds.*' => ['string'],
        ]);

        $drive->updateSettings($data);

        return $this->redirectToDrivePanel()->with('success', 'Οι ρυθμίσεις Google Drive αποθηκεύτηκαν.');
    }

    public function connectGoogleDrive(Request $request, GoogleDriveBackupService $drive): RedirectResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        try {
            return redirect()->away($drive->authorizationUrl($request->user()));
        } catch (RuntimeException $e) {
            return $this->redirectToDrivePanel()->with('error', $e->getMessage());
        }
    }

    public function googleDriveCallback(Request $request, GoogleDriveBackupService $drive): RedirectResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        if ($request->filled('error')) {
            return $this->redirectToDrivePanel()->with('error', 'Η σύνδεση Google Drive ακυρώθηκε.');
        }

        $data = $request->validate([
            'code' => ['required', 'string'],
            'state' => ['required', 'string'],
        ]);

        try {
            $drive->completeOAuth($data['code'], $data['state'], $request->user());
        } catch (RuntimeException $e) {
            return $this->redirectToDrivePanel()->with('error', $e->getMessage());
        }

        return $this->redirectToDrivePanel()->with('success', 'Το Google Drive συνδέθηκε.');
    }

    public function disconnectGoogleDrive(Request $request, GoogleDriveBackupService $drive): RedirectResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        $drive->disconnect();

        return $this->redirectToDrivePanel()->with('success', 'Το Google Drive αποσυνδέθηκε.');
    }

    public function testGoogleDrive(Request $request, GoogleDriveBackupService $drive): RedirectResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        try {
            $drive->writeTestFile();
            $result = $drive->uploadLatestLocalBackups(ignoreEnabled: true);
        } catch (RuntimeException $e) {
            return $this->redirectToDrivePanel()->with('error', $e->getMessage());
        }

        if ($result['error']) {
            return $this->redirectToDrivePanel()->with('error', $result['error']);
        }

        return $this->redirectToDrivePanel()->with('success', 'Το δοκιμαστικό αρχείο γράφτηκε στο Google Drive.');
    }

    public function uploadGoogleDrive(Request $request, GoogleDriveBackupService $drive, ClubBackupProgress $progress): RedirectResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        if (! $drive->publicStatus()['connected']) {
            return $this->redirectToDrivePanel()->with('error', 'Δεν υπάρχει συνδεδεμένο Google Drive.');
        }

        $progress->startAll();
        try {
            $result = $drive->uploadLatestLocalBackups(ignoreEnabled: true);
        } finally {
            $progress->finishAll();
        }

        if ($result['error']) {
            return $this->redirectToDrivePanel()->with('error', $result['error']);
        }

        if ($result['uploaded'] === []) {
            return $this->redirectToDrivePanel()->with(
                'error',
                'Δεν ανέβηκε κανένα αντίγραφο συλλόγου στο Google Drive.',
            );
        }

        return $this->redirectToDrivePanel()->with(
            'success',
            'Ανέβηκαν '.count($result['uploaded']).' αντίγραφα συλλόγων στο Google Drive.',
        );
    }

    public function runScheduled(Request $request, PlatformConfigService $config, ClubBackupProgress $progress): RedirectResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        $progress->startAll();
        ClubBackupJob::dispatch();

        $schedules = $config->get()['backupSchedules'] ?? $config->defaultBackupSchedules();
        $now = now()->toIso8601String();
        foreach (['fullApp', 'perClub'] as $key) {
            if (isset($schedules[$key]) && is_array($schedules[$key])) {
                $schedules[$key]['lastRunAt'] = $now;
            }
        }
        $config->update(['backupSchedules' => $schedules]);

        return back()->with('success', 'Η εργασία backup συλλόγων τέθηκε στην ουρά.');
    }

    public function diagnostics(Request $request): JsonResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        return response()->json([
            'ok' => true,
            'ranAt' => now()->toIso8601String(),
            'counts' => $this->diagnosticCounts(),
        ]);
    }

    /**
     * @return array<string, int>
     */
    public function diagnosticCounts(): array
    {
        return [
            'clubs' => Club::query()->count(),
            'activeClubs' => Club::query()->where('is_active', true)->count(),
            'users' => User::query()->count(),
            'platformAdmins' => User::query()->where('is_platform_admin', true)->count(),
            'athletes' => Athlete::query()->withoutGlobalScopes()->count(),
            'backups' => ClubBackup::query()->count(),
            'exportedBackups' => ClubBackup::query()->where('status', 'exported')->count(),
        ];
    }

    public function googleDriveStatus(Request $request, GoogleDriveBackupService $drive): JsonResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        return response()->json($drive->publicStatus());
    }

    private function redirectToDrivePanel(): RedirectResponse
    {
        return redirect()->to(route('platform.dashboard').'?tab=backup&item=gdrive');
    }
}
