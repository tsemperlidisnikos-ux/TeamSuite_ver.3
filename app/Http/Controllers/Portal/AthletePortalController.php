<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AthleteTransaction;
use App\Models\Attendance;
use App\Models\ProgressReport;
use App\Models\Scopes\ClubScope;
use App\Models\Training;
use App\Support\AthleteSelfScope;
use App\Support\ProgressRating;
use App\Support\Roles;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AthletePortalController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $club = $request->attributes->get('currentClub') ?? $user?->activeClub;
        $role = $user?->is_platform_admin
            ? Roles::PLATFORM_ADMIN
            : $user?->roleInClub($club);

        if ($role !== Roles::ATHLETE) {
            return Inertia::render('Portals/WrongApp', [
                'audience' => 'athlete',
                'roleLabel' => Roles::label($role) ?: 'χρήστης',
            ]);
        }

        $permissions = $user->permissionsInClub($club);
        $canFees = in_array('fees', $permissions, true);
        $canSchedule = in_array('schedule', $permissions, true);
        $canAttendance = in_array('attendance', $permissions, true);
        $canAnnouncements = in_array('announcements', $permissions, true);

        $clubId = $user->active_club_id;
        $athlete = AthleteSelfScope::athleteFor($user, $club);

        $balance = 0.0;
        $trainings = collect();
        $attendanceStats = ['present' => 0, 'absent' => 0, 'rate' => 0];

        if ($athlete && $canFees) {
            $balance = (float) AthleteTransaction::query()->withoutGlobalScopes()
                ->where('athlete_id', $athlete->id)
                ->get(['type', 'amount'])
                ->reduce(function (float $sum, AthleteTransaction $row) {
                    return $sum + ($row->type === 'charge' ? (float) $row->amount : -(float) $row->amount);
                }, 0.0);
        }

        if ($athlete && $canSchedule) {
            $classIds = AthleteSelfScope::classIdsFor($user, $club) ?? [];
            $trainings = Training::query()->withoutGlobalScopes()
                ->where('club_id', $athlete->club_id)
                ->where('starts_at', '>=', now()->subDay())
                ->whereIn('academy_class_id', $classIds === [] ? ['00000000-0000-0000-0000-000000000000'] : $classIds)
                ->orderBy('starts_at')
                ->limit(10)
                ->get(['id', 'title', 'starts_at']);
        }

        if ($athlete && $canAttendance) {
            $records = Attendance::query()->withoutGlobalScopes()
                ->where('athlete_id', $athlete->id)
                ->limit(200)
                ->get(['status']);
            $present = $records->where('status', 'present')->count();
            $absent = $records->where('status', 'absent')->count();
            $total = $present + $absent;
            $attendanceStats = [
                'present' => $present,
                'absent' => $absent,
                'rate' => $total > 0 ? (int) round(($present / $total) * 100) : 0,
            ];
        }

        $announcements = collect();
        if ($canAnnouncements && $clubId && $athlete) {
            $classIds = AthleteSelfScope::classIdsFor($user, $club) ?? [];
            $announcements = Announcement::query()
                ->withoutGlobalScope(ClubScope::class)
                ->where('club_id', $clubId)
                ->latest('published_at')
                ->limit(50)
                ->get(['id', 'title', 'body', 'published_at', 'audience', 'meta'])
                ->filter(fn (Announcement $announcement) => $announcement->isVisibleToAthlete(
                    (string) $athlete->id,
                    (string) ($user->email ?? ''),
                    $classIds,
                ))
                ->take(20)
                ->values()
                ->map(fn (Announcement $a) => [
                    'id' => $a->id,
                    'title' => $a->title,
                    'body' => $a->body,
                    'published_at' => optional($a->published_at)?->toIso8601String(),
                    'image_url' => $a->imageUrl(),
                ]);
        }

        $progressReports = $athlete
            ? ProgressReport::query()->withoutGlobalScopes()
                ->where('athlete_id', $athlete->id)
                ->latest('report_date')
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn (ProgressReport $report) => ProgressRating::toArray($report))
                ->filter(fn (array $row) => (bool) ($row['visible_to_family'] ?? true))
                ->values()
            : collect();

        return Inertia::render('Portals/AthleteHome', [
            'athlete' => $athlete ? [
                'id' => $athlete->id,
                'first_name' => $athlete->first_name,
                'last_name' => $athlete->last_name,
                'health_card' => (bool) $athlete->health_card,
                'health_card_expires' => optional($athlete->health_card_expires)->format('Y-m-d'),
                'class_name' => null,
            ] : null,
            'balance' => $canFees ? round($balance, 2) : null,
            'trainings' => $trainings,
            'announcements' => $announcements,
            'attendanceStats' => $canAttendance ? $attendanceStats : null,
            'progress_reports' => $progressReports,
            'progress_skill_labels' => ProgressRating::skillLabels(),
            'permissions' => $permissions,
        ]);
    }
}
