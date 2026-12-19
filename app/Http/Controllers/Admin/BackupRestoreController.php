<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithClubResource;
use App\Http\Controllers\Controller;
use App\Models\AcademyClass;
use App\Models\Announcement;
use App\Models\Athlete;
use App\Models\AthleteTransaction;
use App\Models\Attendance;
use App\Models\Club;
use App\Models\ClubBackup;
use App\Models\ClubSetting;
use App\Models\Coach;
use App\Models\Facility;
use App\Models\Sport;
use App\Models\SportMatch;
use App\Models\Training;
use App\Services\Backup\ClubBackupProgress;
use App\Services\Backup\TeamSuiteBackupParser;
use App\Services\Backup\TeamSuiteBackupRestoreService;
use App\Services\Backup\TeamSuiteClubExporter;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupRestoreController extends Controller
{
    use InteractsWithClubResource;

    public function index(Request $request): Response
    {
        $clubId = null;
        try {
            $clubId = $this->clubId($request);
        } catch (\Throwable) {
            // platform without club context
        }

        $verify = null;
        if ($request->session()->pull('backup_just_restored')) {
            $restoredClubId = $request->session()->pull('backup_restored_club_id') ?: $clubId;
            if ($restoredClubId) {
                $verify = $this->clubCounts($restoredClubId);
            }
        }

        return Inertia::render('Admin/Settings/Backup', [
            'lastDryRun' => $request->session()->get('backup_dry_run'),
            'verify' => $verify,
            'currentCounts' => $clubId ? $this->clubCounts($clubId) : null,
            'canQuickClubBackup' => $this->userCanQuickClubBackup($request),
            'schedule' => $clubId ? $this->scheduleFor($clubId) : null,
        ]);
    }

    public function updateSchedule(Request $request): RedirectResponse
    {
        $this->assertCanQuickClubBackup($request);
        $data = $request->validate([
            'kind' => ['required', 'in:once,daily,weekly'],
            'date' => ['nullable', 'date'],
            'time' => ['required', 'date_format:H:i'],
            'weekday' => ['nullable', 'integer', 'min:0', 'max:6'],
            'enabled' => ['boolean'],
        ]);

        $clubId = $this->clubId($request);
        $settings = ClubSetting::query()->where('club_id', $clubId)->first();
        if (! $settings) {
            $settings = new ClubSetting;
            $settings->id = (string) Str::uuid();
            $settings->club_id = $clubId;
        }
        $profile = $settings->profile ?? [];
        $profile['backup_schedule'] = [
            'kind' => $data['kind'],
            'date' => $data['date'] ?? null,
            'time' => $data['time'],
            'weekday' => isset($data['weekday']) ? (int) $data['weekday'] : null,
            'enabled' => filter_var($data['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN),
        ];
        $settings->profile = $profile;
        $settings->save();

        return redirect()
            ->route('admin.settings.backup.index')
            ->with('success', 'Το πρόγραμμα backup αποθηκεύτηκε.');
    }

    /**
     * Full club JSON backup (legacy TeamSuite Club envelope — importable via restore).
     */
    public function download(Request $request, TeamSuiteClubExporter $exporter, ClubBackupProgress $progress): StreamedResponse
    {
        $this->assertCanQuickClubBackup($request);

        $clubId = $this->clubId($request);
        $club = Club::query()->findOrFail($clubId);
        $progress->startClub($clubId);
        try {
            $payload = $exporter->export($club);
        } finally {
            $progress->finishClub($clubId);
        }
        $filename = 'teamsuite-'.$club->slug.'-'.now()->format('Y-m-d_H-i').'.json';

        return response()->streamDownload(function () use ($payload) {
            echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        }, $filename, [
            'Content-Type' => 'application/json; charset=UTF-8',
        ]);
    }

    public function preview(Request $request, TeamSuiteBackupRestoreService $restore): RedirectResponse
    {
        $this->assertCanQuickClubBackup($request);
        $restore->prepareLongRunningRestore();

        $request->validate([
            'backup_file' => ['required', 'file', 'max:51200'],
        ]);

        $uploaded = $request->file('backup_file');
        $json = file_get_contents($uploaded->getRealPath());
        abort_unless(is_string($json) && $json !== '', 422, 'Άδειο αρχείο backup.');

        $result = $restore->dryRun($json, $request->user());

        // Keep large JSON on disk only — never in session (club backups can be 10–20MB+).
        $path = 'backup-pending/'.($request->user()?->id ?? 'anon').'-'.now()->timestamp.'.json';
        Storage::disk('local')->put($path, $json);

        $request->session()->forget('backup_pending_json');
        $request->session()->put('backup_pending_path', $path);
        $parsed = $result['parsed'] ?? [];
        $request->session()->flash('backup_dry_run', [
            'counts' => $result['counts'],
            'clubExists' => $result['clubExists'],
            'backupId' => $result['backup']->id,
            'sourceClubId' => $result['backup']->source_club_id,
            'scope' => $result['backup']->scope,
            'clubName' => $parsed['clubs'][0]['name'] ?? null,
            'fileBytes' => strlen($json),
        ]);

        return redirect()->route('admin.settings.backup.index');
    }

    public function restore(Request $request, TeamSuiteBackupRestoreService $restore): RedirectResponse
    {
        $this->assertCanQuickClubBackup($request);
        $restore->prepareLongRunningRestore();

        $data = $request->validate([
            'backup_id' => ['required', 'string'],
            'mode' => ['required', 'in:merge,replace'],
        ]);

        $path = $request->session()->get('backup_pending_path');
        abort_unless(
            is_string($path) && Storage::disk('local')->exists($path),
            422,
            'Λείπει το αρχείο προεπισκόπησης. Ανεβάστε ξανά το JSON.'
        );

        $json = Storage::disk('local')->get($path);
        abort_unless(is_string($json) && $json !== '', 422, 'Άδειο αρχείο προεπισκόπησης.');

        try {
            $parsed = app(TeamSuiteBackupParser::class)->parse($json);
            $backup = ClubBackup::query()->findOrFail($data['backup_id']);
            $counts = $restore->restoreClub($parsed, $data['mode'], $backup);
            $restoredClub = Club::query()->findOrFail($backup->fresh()->club_id);
            $restore->activateClubForUser($request->user(), $restoredClub);
        } catch (\Throwable $e) {
            report($e);

            return redirect()
                ->route('admin.settings.backup.index')
                ->with('error', 'Η επαναφορά απέτυχε: '.$e->getMessage());
        }

        Storage::disk('local')->delete($path);
        $request->session()->forget(['backup_pending_json', 'backup_pending_path', 'backup_dry_run']);
        $request->session()->put('backup_just_restored', true);
        $request->session()->put('backup_restored_club_id', $restoredClub->id);

        $activeInDb = (int) ($counts['activeAthletes'] ?? 0);
        $activeInBackup = (int) ($counts['activeAthletesInBackup'] ?? 0);
        $skipped = (int) ($counts['studentsSkipped'] ?? 0);
        $success = 'Η επαναφορά ολοκληρώθηκε: '.$restoredClub->name
            .' · Ενεργοί αθλητές '.$activeInDb
            .($activeInBackup > 0 ? ' / '.$activeInBackup.' στο backup' : '');
        if ($skipped > 0) {
            $success .= ' · Παραλείφθηκαν '.$skipped.' εγγραφές αθλητών';
        }
        if ($activeInBackup > 0 && $activeInDb !== $activeInBackup) {
            $success .= ' · Προσοχή: διαφορά ενεργών με το backup';
        }

        return redirect()
            ->route('admin.settings.backup.index')
            ->with('success', $success)
            ->with('backup_dry_run', [
                'counts' => $counts,
                'clubExists' => true,
                'backupId' => $backup->id,
                'restored' => true,
                'mode' => $data['mode'],
                'clubName' => $restoredClub->name,
                'sourceClubId' => $restoredClub->id,
            ]);
    }

    /**
     * @return array<string, int>
     */
    private function clubCounts(string $clubId): array
    {
        return [
            'athletes' => Athlete::query()->withoutGlobalScopes()->where('club_id', $clubId)->count(),
            'classes' => AcademyClass::query()->withoutGlobalScopes()->where('club_id', $clubId)->count(),
            'coaches' => Coach::query()->withoutGlobalScopes()->where('club_id', $clubId)->count(),
            'transactions' => AthleteTransaction::query()->withoutGlobalScopes()->where('club_id', $clubId)->count(),
            'attendance' => Attendance::query()->withoutGlobalScopes()->where('club_id', $clubId)->count(),
            'trainings' => Training::query()->withoutGlobalScopes()->where('club_id', $clubId)->count(),
            'matches' => SportMatch::query()->withoutGlobalScopes()->where('club_id', $clubId)->count(),
            'announcements' => Announcement::query()->withoutGlobalScopes()->where('club_id', $clubId)->count(),
            'sports' => Sport::query()->withoutGlobalScopes()->where('club_id', $clubId)->count(),
            'facilities' => Facility::query()->withoutGlobalScopes()->where('club_id', $clubId)->count(),
        ];
    }

    /**
     * @return array{kind: string, date: string|null, time: string, weekday: int|null, enabled: bool}
     */
    private function scheduleFor(string $clubId): array
    {
        $settings = ClubSetting::query()->where('club_id', $clubId)->first();
        $schedule = is_array($settings?->profile['backup_schedule'] ?? null)
            ? $settings->profile['backup_schedule']
            : [];

        return [
            'kind' => in_array($schedule['kind'] ?? '', ['once', 'daily', 'weekly'], true) ? $schedule['kind'] : 'once',
            'date' => $schedule['date'] ?? null,
            'time' => $schedule['time'] ?? '18:00',
            'weekday' => isset($schedule['weekday']) ? (int) $schedule['weekday'] : 1,
            'enabled' => (bool) ($schedule['enabled'] ?? false),
        ];
    }

    private function userCanQuickClubBackup(Request $request): bool
    {
        $user = $request->user();
        $club = $request->attributes->get('currentClub') ?? $user?->activeClub;

        return Roles::canQuickClubBackup(
            (bool) $user?->is_platform_admin,
            $user?->roleInClub($club),
        );
    }

    private function assertCanQuickClubBackup(Request $request): void
    {
        abort_unless(
            $this->userCanQuickClubBackup($request),
            403,
            'Μόνο διαχειριστής πλατφόρμας, διαχειριστής συλλόγου ή γραμματεία μπορούν να διαχειριστούν backup.',
        );
    }
}
