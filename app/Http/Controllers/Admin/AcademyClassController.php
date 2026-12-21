<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesClubResources;
use App\Http\Controllers\Admin\Concerns\InteractsWithClubResource;
use App\Http\Controllers\Controller;
use App\Models\AcademyClass;
use App\Models\Athlete;
use App\Models\AthleteTransaction;
use App\Models\Attendance;
use App\Models\ClubSeason;
use App\Models\Coach;
use App\Models\ScheduleSlot;
use App\Models\Sport;
use App\Models\Training;
use App\Services\Trainings\MissingAttendanceTrainings;
use App\Support\AdminClubResources;
use App\Support\CoachClassScope;
use App\Support\FamilyRoleAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AcademyClassController extends Controller
{
    use HandlesClubResources;
    use InteractsWithClubResource;

    public function __construct(
        private readonly MissingAttendanceTrainings $missingAttendance,
    ) {}

    protected function config(): array
    {
        return AdminClubResources::get('classes');
    }

    public function index(Request $request): Response
    {
        $config = $this->config();
        $q = trim((string) $request->query('q', ''));
        $sport = trim((string) $request->query('sport', ''));
        $seasonId = trim((string) $request->query('season_id', ''));
        $tab = $request->query('tab', 'active') === 'inactive' ? 'inactive' : 'active';

        $allowedClassIds = FamilyRoleAccess::scopedClassIds($request);
        $isFamily = FamilyRoleAccess::isFamily($request);

        $items = $this->clubQuery(AcademyClass::class, $request)
            ->when($allowedClassIds !== null, function ($builder) use ($allowedClassIds) {
                $builder->whereIn('id', $allowedClassIds === [] ? ['00000000-0000-0000-0000-000000000000'] : $allowedClassIds);
            })
            ->withCount('athletes')
            ->with(['coach:id,first_name,last_name', 'season:id,name,starts_on,ends_on'])
            ->when($q !== '', function ($builder) use ($q) {
                $like = '%'.$q.'%';
                $op = config('database.default') === 'pgsql' ? 'ilike' : 'like';
                $builder->where(function ($w) use ($like, $op) {
                    $w->where('name', $op, $like)
                        ->orWhere('sport', $op, $like)
                        ->orWhere('age_group', $op, $like);
                });
            })
            ->when($seasonId !== '', fn ($b) => $b->where('club_season_id', $seasonId))
            ->when($sport !== '', fn ($b) => $b->where('sport', $sport))
            ->when($tab === 'inactive', function ($builder) {
                $builder->where(function ($w) {
                    $w->where('meta->manual_inactive', true)
                        ->orWhere('meta->manualInactive', true);
                });
            })
            ->when($tab === 'active', function ($builder) {
                $builder->where(function ($w) {
                    $w->whereNull('meta->manual_inactive')
                        ->orWhere('meta->manual_inactive', false)
                        ->orWhere('meta->manual_inactive', '0');
                })->where(function ($w) {
                    $w->whereNull('meta->manualInactive')
                        ->orWhere('meta->manualInactive', false)
                        ->orWhere('meta->manualInactive', '0');
                });
            })
            ->orderBy('name')
            ->paginate(10_000)
            ->withQueryString()
            ->through(fn (AcademyClass $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'sport' => $c->sport,
                'age_group' => $c->age_group,
                'gender' => $c->gender,
                'monthly_fee' => $c->monthly_fee,
                'athletes_count' => $c->athletes_count,
                'season_id' => $c->club_season_id,
                'season_name' => $this->seasonShortLabel($c->season),
                'coach_name' => $c->coach
                    ? trim($c->coach->last_name.' '.$c->coach->first_name)
                    : null,
                'manual_inactive' => (bool) (($c->meta['manual_inactive'] ?? $c->meta['manualInactive'] ?? false)),
            ]);

        $missing = $isFamily ? [] : $this->missingAttendance->forClub($this->clubId($request), $allowedClassIds);
        $firstMissing = $missing[0] ?? null;

        $seasons = $this->clubQuery(ClubSeason::class, $request)
            ->orderByDesc('starts_on')
            ->orderBy('name')
            ->get(['id', 'name', 'starts_on', 'ends_on', 'is_active'])
            ->map(fn (ClubSeason $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'label' => $this->seasonShortLabel($s),
                'is_active' => (bool) $s->is_active,
            ])
            ->values();

        $registeredSports = $this->clubQuery(Sport::class, $request)
            ->orderBy('name')
            ->pluck('name')
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->values();

        $classSports = $this->clubQuery(AcademyClass::class, $request)
            ->whereNotNull('sport')
            ->where('sport', '!=', '')
            ->distinct()
            ->orderBy('sport')
            ->pluck('sport')
            ->map(fn ($name) => trim((string) $name))
            ->filter();

        $sports = $registeredSports
            ->merge($classSports)
            ->unique(fn ($name) => mb_strtolower($name))
            ->sort(fn ($a, $b) => strcasecmp($a, $b))
            ->values();

        return Inertia::render('Admin/Classes/Index', [
            'title' => $config['title'],
            'items' => $items,
            'fields' => $config['fields'],
            'routes' => [
                'index' => 'admin.classes.index',
                'store' => 'admin.classes.store',
                'update' => 'admin.classes.update',
                'destroy' => 'admin.classes.destroy',
                'show' => 'admin.classes.show',
            ],
            'filters' => [
                'q' => $q,
                'sport' => $sport,
                'season_id' => $seasonId,
                'tab' => $tab,
            ],
            'seasons' => $seasons,
            'sports' => $sports,
            'coaches' => $this->clubQuery(Coach::class, $request)
                ->where('is_active', true)
                ->orderBy('last_name')
                ->get(['id', 'first_name', 'last_name']),
            'missingAttendanceCount' => count($missing),
            'missingAttendanceHref' => $firstMissing
                ? route('admin.attendance.index', [
                    'class_id' => $firstMissing['class_id'],
                    'date' => $firstMissing['date'],
                ])
                : route('admin.trainings.index'),
            'canManage' => ! $isFamily,
        ]);
    }

    private function seasonShortLabel(?ClubSeason $season): string
    {
        if (! $season) {
            return '—';
        }

        $named = trim((string) $season->name);
        if ($named !== '' && preg_match('/\d{4}[-–]\d{2,4}/u', $named, $match) === 1) {
            return str_replace('–', '-', $match[0]);
        }

        $startYear = optional($season->starts_on)?->format('Y');
        $endYearShort = optional($season->ends_on)?->format('y');
        if ($startYear && $endYearShort) {
            return $startYear.'-'.$endYearShort;
        }

        return $named !== '' ? $named : '—';
    }

    public function show(Request $request, string $id): Response
    {
        $this->assertCoachCanAccessClass($request, $id);

        $class = $this->clubQuery(AcademyClass::class, $request)
            ->with(['coach:id,first_name,last_name'])
            ->findOrFail($id);

        $familyAthleteIds = FamilyRoleAccess::athleteIds($request);
        $isFamily = $familyAthleteIds !== null;

        $athletes = $class->athletes()
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->when($isFamily, fn ($builder) => $builder->whereIn('athletes.id', $familyAthleteIds ?: ['']))
            ->get([
                'athletes.id',
                'first_name',
                'last_name',
                'status',
                'email',
                'phone',
                'monthly_fee',
                'birth_date',
                'health_card',
                'meta',
            ]);

        $available = $isFamily
            ? collect()
            : $this->clubQuery(Athlete::class, $request)
                ->where('status', '!=', 'inactive')
                ->whereDoesntHave('classes', fn ($q) => $q->where('academy_classes.id', $class->id))
                ->orderBy('last_name')
                ->limit(200)
                ->get(['id', 'first_name', 'last_name', 'status']);

        $athleteIds = $athletes->pluck('id');
        $scopedAthleteIds = $athleteIds->isEmpty() ? [''] : $athleteIds->all();

        $trainingIds = Training::query()->withoutGlobalScopes()
            ->where('club_id', $class->club_id)
            ->where('academy_class_id', $class->id)
            ->pluck('id');

        $attendanceRows = Attendance::query()->withoutGlobalScopes()
            ->where('club_id', $class->club_id)
            ->whereIn('athlete_id', $scopedAthleteIds)
            ->where(function ($query) use ($class, $trainingIds) {
                $query->where('meta->class_id', $class->id);
                if ($trainingIds->isNotEmpty()) {
                    $query->orWhereIn('training_id', $trainingIds);
                }
            })
            ->get(['athlete_id', 'status']);

        $attendanceByAthlete = $attendanceRows
            ->groupBy('athlete_id')
            ->map(fn ($rows) => [
                'present' => $rows->where('status', 'present')->count(),
                'total' => $rows->count(),
            ]);

        $present = $attendanceRows->where('status', 'present')->count();
        $totalAtt = $attendanceRows->count();

        $moneyRows = AthleteTransaction::query()->withoutGlobalScopes()
            ->where('club_id', $class->club_id)
            ->whereIn('athlete_id', $scopedAthleteIds)
            ->whereIn('type', ['charge', 'payment'])
            ->selectRaw('athlete_id, type, sum(amount) as total')
            ->groupBy('athlete_id', 'type')
            ->get();

        $moneyByAthlete = [];
        foreach ($moneyRows as $row) {
            $moneyByAthlete[$row->athlete_id][$row->type] = (float) $row->total;
        }

        $charges = (float) $moneyRows->where('type', 'charge')->sum('total');
        $payments = (float) $moneyRows->where('type', 'payment')->sum('total');

        $weekday = (int) now()->dayOfWeek; // 0=Sun
        $scheduleSlots = ScheduleSlot::query()->withoutGlobalScopes()
            ->where('club_id', $class->club_id)
            ->where('academy_class_id', $class->id)
            ->orderBy('weekday')
            ->orderBy('starts_at')
            ->get(['id', 'weekday', 'starts_at', 'ends_at', 'title', 'meta'])
            ->map(fn (ScheduleSlot $s) => [
                'id' => $s->id,
                'weekday' => $s->weekday,
                'starts_at' => $s->starts_at,
                'ends_at' => $s->ends_at,
                'title' => $s->title,
                'location' => is_array($s->meta) ? ($s->meta['location'] ?? null) : null,
            ]);

        $todayTrainings = Training::query()->withoutGlobalScopes()
            ->where('club_id', $class->club_id)
            ->where('academy_class_id', $class->id)
            ->whereDate('starts_at', now()->toDateString())
            ->orderBy('starts_at')
            ->get(['id', 'title', 'starts_at', 'ends_at', 'notes', 'status', 'meta'])
            ->map(fn (Training $t) => [
                'id' => $t->id,
                'title' => $t->title ?: 'Προπόνηση',
                'starts_at' => optional($t->starts_at)->format('H:i'),
                'ends_at' => optional($t->ends_at)->format('H:i'),
                'location' => Training::locationLabel(
                    $t->title,
                    is_array($t->meta) ? $t->meta : [],
                ),
                'notes' => $t->notes,
                'status' => $t->status,
                'type' => 'Προπόνηση',
            ]);

        $seats = $class->max_students
            ? $athletes->count().' / '.$class->max_students
            : (string) $athletes->count();

        return Inertia::render('Admin/Classes/Show', [
            'classItem' => [
                'id' => $class->id,
                'name' => $class->name,
                'sport' => $class->sport,
                'age_group' => $class->age_group,
                'gender' => $class->gender,
                'monthly_fee' => $class->monthly_fee,
                'max_students' => $class->max_students,
                'schedule_summary' => $class->schedule_summary,
                'coach_id' => $class->coach_id,
                'coach_name' => $class->coach
                    ? trim($class->coach->last_name.' '.$class->coach->first_name)
                    : null,
            ],
            'athletes' => $athletes->map(function (Athlete $a) use ($attendanceByAthlete, $moneyByAthlete) {
                $birth = $a->birth_date;
                $age = $birth
                    ? (int) floor((now()->getTimestamp() - $birth->getTimestamp()) / (365.25 * 24 * 60 * 60))
                    : null;
                $meta = is_array($a->meta) ? $a->meta : [];
                $registration = trim((string) ($meta['registration_number'] ?? $meta['registrationNumber'] ?? ''));
                $attendance = $attendanceByAthlete->get($a->id, ['present' => 0, 'total' => 0]);
                $athleteCharges = (float) ($moneyByAthlete[$a->id]['charge'] ?? 0);
                $athletePayments = (float) ($moneyByAthlete[$a->id]['payment'] ?? 0);
                $owed = round(max(0, $athleteCharges - $athletePayments), 2);

                return [
                    'id' => $a->id,
                    'first_name' => $a->first_name,
                    'last_name' => $a->last_name,
                    'status' => $a->status,
                    'email' => $a->email,
                    'phone' => $a->phone,
                    'monthly_fee' => $a->monthly_fee,
                    'registration_number' => $registration !== '' ? $registration : null,
                    'birth_date' => optional($a->birth_date)->format('Y-m-d'),
                    'birth_year' => optional($a->birth_date)->format('Y'),
                    'age' => $age,
                    'health_card' => (bool) $a->health_card,
                    'fees_current' => $owed <= 0,
                    'attendance_present' => $attendance['present'],
                    'attendance_total' => $attendance['total'],
                    'uniform_size' => trim((string) ($meta['uniform_size'] ?? $meta['uniformSize'] ?? '')) ?: null,
                    'jersey_number' => trim((string) ($meta['jersey_number'] ?? $meta['jerseyNumber'] ?? '')) ?: null,
                    'is_primary' => (bool) $a->pivot->is_primary,
                ];
            }),
            'availableAthletes' => $available,
            'coaches' => $this->clubQuery(Coach::class, $request)
                ->where('is_active', true)
                ->orderBy('last_name')
                ->get(['id', 'first_name', 'last_name']),
            'classStats' => [
                'attendance_pct' => $totalAtt > 0 ? (int) round(($present / $totalAtt) * 100) : null,
                'owed' => round(max(0, $charges - $payments), 2),
                'seats' => $seats,
                'club_seats' => null,
                'roster_count' => $athletes->count(),
            ],
            'scheduleSlots' => $scheduleSlots,
            'todayEvents' => $todayTrainings,
            'todayWeekday' => $weekday,
            'canManage' => ! $isFamily,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $config = $this->config();
        $validated = $request->validate(array_merge($config['rules'], [
            'coach_id' => 'nullable|uuid',
            'gender' => 'nullable|string|max:40',
            'max_students' => 'nullable|integer|min:0',
            'schedule_summary' => 'nullable|string|max:500',
        ]));

        $this->applyCoachSport($request, $validated);

        $class = $this->clubResourceStore($request, AcademyClass::class, $validated);

        return redirect()
            ->route('admin.classes.show', $class->id)
            ->with('success', 'Το τμήμα δημιουργήθηκε.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $config = $this->config();
        $validated = $request->validate(array_merge($config['rules'], [
            'coach_id' => 'nullable|uuid',
            'gender' => 'nullable|string|max:40',
            'max_students' => 'nullable|integer|min:0',
            'schedule_summary' => 'nullable|string|max:500',
        ]));

        $this->assertCoachCanAccessClass($request, $id);
        $this->applyCoachSport($request, $validated);
        $this->clubResourceUpdate($request, AcademyClass::class, $id, $validated);

        return redirect()
            ->route('admin.classes.show', $id)
            ->with('success', 'Το τμήμα ενημερώθηκε.');
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        $this->assertCoachCanAccessClass($request, $id);
        $this->clubResourceDestroy($request, AcademyClass::class, $id);

        return redirect()
            ->route('admin.classes.index')
            ->with('success', 'Το τμήμα διαγράφηκε.');
    }

    public function attachAthlete(Request $request, string $id): RedirectResponse
    {
        $data = $request->validate([
            'athlete_id' => 'required|uuid',
            'is_primary' => 'boolean',
        ]);

        $this->assertCoachCanAccessClass($request, $id);
        $class = $this->clubQuery(AcademyClass::class, $request)->findOrFail($id);
        $athlete = $this->clubQuery(Athlete::class, $request)->findOrFail($data['athlete_id']);

        $class->athletes()->syncWithoutDetaching([
            $athlete->id => ['is_primary' => filter_var($data['is_primary'] ?? false, FILTER_VALIDATE_BOOLEAN)],
        ]);

        return back()->with('success', 'Ο αθλητής προστέθηκε στο τμήμα.');
    }

    public function detachAthlete(Request $request, string $id, string $athleteId): RedirectResponse
    {
        $this->assertCoachCanAccessClass($request, $id);
        $class = $this->clubQuery(AcademyClass::class, $request)->findOrFail($id);
        $class->athletes()->detach($athleteId);

        return back()->with('success', 'Ο αθλητής αφαιρέθηκε από το τμήμα.');
    }

    private function assertCoachCanAccessClass(Request $request, string $classId): void
    {
        $allowedClassIds = FamilyRoleAccess::scopedClassIds($request);
        abort_unless(CoachClassScope::allowsClass($allowedClassIds, $classId), 404);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function applyCoachSport(Request $request, array &$validated): void
    {
        $sport = CoachClassScope::sportForRequest($request);
        if ($sport) {
            $validated['sport'] = $sport;
        }
    }
}
