<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithClubResource;
use App\Http\Controllers\Controller;
use App\Jobs\SendHealthCardNoticeEmailsJob;
use App\Models\AcademyClass;
use App\Models\Announcement;
use App\Models\Association;
use App\Models\Athlete;
use App\Models\AthleteChangeLog;
use App\Models\AthleteDocument;
use App\Models\AthleteTransaction;
use App\Models\Attendance;
use App\Models\ClothingPackage;
use App\Models\Club;
use App\Models\ClubActivityLog;
use App\Models\Coach;
use App\Models\ProgressReport;
use App\Models\RegistrationApplication;
use App\Models\Scopes\ClubScope;
use App\Models\SizeChart;
use App\Models\Sport;
use App\Models\Training;
use App\Services\Athletes\AthleteCsvService;
use App\Services\Audit\ClubActivityLogger;
use App\Services\Audit\ClubActivityNarrator;
use App\Services\Fees\AthleteSeasonLedger;
use App\Services\Gdpr\AmkaService;
use App\Support\ClothingPackageIds;
use App\Support\CoachClassScope;
use App\Support\FamilyRoleAccess;
use App\Support\GreekGivenName;
use App\Support\PreferredNotifyEmail;
use App\Support\ProgressRating;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AthleteController extends Controller
{
    use InteractsWithClubResource;

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $status = $this->athleteListStatus($request);
        $sport = trim((string) $request->query('sport', ''));
        $classId = $request->query('class_id');
        $user = $request->user();
        $club = $request->attributes->get('currentClub') ?? $user?->activeClub;
        $clubRole = $user?->roleInClub($club);
        $isPlatformAdmin = (bool) $user?->is_platform_admin;
        $isDoctor = ! $isPlatformAdmin && $clubRole === Roles::DOCTOR;
        $isCoach = ! $isPlatformAdmin && $clubRole === Roles::COACH;
        $canAmka = Roles::canAccessAmka($isPlatformAdmin, $clubRole);
        $canBulkEdit = Roles::canBulkEditAthletes($isPlatformAdmin);
        $canManageJoinForms = Roles::canManageRegistrationForms($isPlatformAdmin, $clubRole);
        $allowedClassIds = $this->coachClassIds($request);
        $familyAthleteIds = FamilyRoleAccess::athleteIds($request);
        $isFamily = $familyAthleteIds !== null;

        $query = $this->clubQuery(Athlete::class, $request)
            ->with(['classes:id,name']);

        if ($isFamily) {
            $query->whereIn('id', $familyAthleteIds ?: ['']);
        }

        if ($isCoach && $allowedClassIds !== null) {
            if ($allowedClassIds === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('classes', fn ($c) => $c->whereIn('academy_classes.id', $allowedClassIds));
            }
        }

        if ($q !== '') {
            $like = '%'.$q.'%';
            $op = config('database.default') === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($w) use ($like, $op, $isDoctor) {
                $w->where('first_name', $op, $like)
                    ->orWhere('last_name', $op, $like);
                if (! $isDoctor) {
                    $w->orWhere('email', $op, $like)
                        ->orWhere('phone', $op, $like)
                        ->orWhere('guardian_name', $op, $like);
                }
            });
        }

        if (in_array($status, ['active', 'inactive', 'trial'], true)) {
            $query->where('status', $status);
        }

        if ($sport === 'none') {
            $query->where(function ($w) {
                $w->whereNull('sport')->orWhere('sport', '');
            });
        } elseif ($sport !== '') {
            $query->where('sport', 'like', '%'.$sport.'%');
        }

        if ($classId === 'none') {
            $query->whereDoesntHave('classes');
        } elseif (is_string($classId) && $classId !== '') {
            $query->whereHas('classes', fn ($c) => $c->where('academy_classes.id', $classId));
        }

        // Full list with scroll in the UI (no page splits).
        $rows = $query->orderBy('last_name')->orderBy('first_name')
            ->paginate(10_000)
            ->withQueryString()
            ->through(function (Athlete $a) use ($isDoctor, $canAmka) {
                $row = [
                    'id' => $a->id,
                    'first_name' => $a->first_name,
                    'last_name' => $a->last_name,
                    'email' => $isDoctor ? null : $a->email,
                    'phone' => $isDoctor ? null : $a->phone,
                    'guardian_name' => $isDoctor ? null : $a->guardian_name,
                    'guardian_phone' => $isDoctor ? null : $a->guardian_phone,
                    'photo_url' => $a->photo_url ?? data_get($a->meta, 'photo_url'),
                    'status' => $a->status,
                    'sport' => $a->sport,
                    'monthly_fee' => $isDoctor ? null : $a->monthly_fee,
                    'health_card' => $a->health_card,
                    'health_card_expires' => optional($a->health_card_expires)->format('Y-m-d'),
                    'class_names' => $a->classes->pluck('name')->implode(', '),
                ];
                if ($isDoctor || $canAmka) {
                    $row['amka'] = $canAmka ? ($a->amka_encrypted ?: null) : null;
                    $row['amka_set'] = filled($a->amka_encrypted);
                }

                return $row;
            });

        $clubId = $this->clubId($request);
        $today = Carbon::today();
        $soon = $today->copy()->addDays(30);

        $healthNoticeRows = $this->clubQuery(Athlete::class, $request)
            ->when($isFamily, fn ($builder) => $builder->whereIn('id', $familyAthleteIds ?: ['']))
            ->whereNotNull('health_card_expires')
            ->whereDate('health_card_expires', '<=', $soon)
            ->orderBy('health_card_expires')
            ->limit(100)
            ->get(['id', 'first_name', 'last_name', 'health_card_expires'])
            ->map(function (Athlete $a) use ($today) {
                $expires = $a->health_card_expires;
                $status = $expires->lt($today) ? 'expired' : 'soon';

                return [
                    'id' => $a->id,
                    'name' => trim($a->last_name.' '.$a->first_name),
                    'expires' => $expires->format('Y-m-d'),
                    'status' => $status,
                ];
            })
            ->values();

        $pendingApplications = $isFamily
            ? collect()
            : RegistrationApplication::query()
                ->withoutGlobalScopes()
                ->where('club_id', $clubId)
                ->whereIn('status', ['pending', 'new', 'waiting'])
                ->orderByDesc('created_at')
                ->limit(50)
                ->get([
                    'id',
                    'type',
                    'status',
                    'first_name',
                    'last_name',
                    'email',
                    'phone',
                    'form_snapshot',
                    'signature_path',
                    'created_at',
                ])
                ->map(function (RegistrationApplication $app) use ($isCoach, $allowedClassIds) {
                    $snapshot = is_array($app->form_snapshot) ? $app->form_snapshot : [];
                    $appClassId = $snapshot['class_id'] ?? $snapshot['classId'] ?? null;
                    if ($isCoach && $allowedClassIds !== null) {
                        if (! is_string($appClassId) || ! in_array($appClassId, $allowedClassIds, true)) {
                            return null;
                        }
                    }

                    return [
                        'id' => $app->id,
                        'type' => $app->type,
                        'status' => $app->status,
                        'first_name' => $app->first_name,
                        'last_name' => $app->last_name,
                        'email' => $app->email,
                        'phone' => $app->phone,
                        'amka' => $snapshot['amka'] ?? $snapshot['AMKA'] ?? null,
                        'guardian_name' => $snapshot['guardian_name']
                            ?? $snapshot['guardianName']
                            ?? null,
                        'guardian_phone' => $snapshot['guardian_phone']
                            ?? $snapshot['guardianPhone']
                            ?? $app->phone,
                        'class_id' => $appClassId,
                        'notes' => $snapshot['notes'] ?? $snapshot['comments'] ?? null,
                        'join_form_url' => $this->registrationFormImageUrl($app),
                        'created_at' => optional($app->created_at)->toIso8601String(),
                    ];
                })
                ->filter()
                ->values();

        $classesQuery = $this->clubQuery(AcademyClass::class, $request)->orderBy('name');
        if ($isCoach && $allowedClassIds !== null) {
            $classesQuery->whereIn('id', $allowedClassIds ?: ['']);
        }
        if ($isFamily) {
            $familyClassIds = FamilyRoleAccess::scopedClassIds($request) ?? [];
            $classesQuery->whereIn('id', $familyClassIds ?: ['']);
        }

        $statsQuery = $this->clubQuery(Athlete::class, $request);
        if ($isFamily) {
            $statsQuery->whereIn('id', $familyAthleteIds ?: ['']);
        }

        $licenseUsage = $isFamily ? null : $this->licenseUsageForClub($club);

        return Inertia::render('Admin/Athletes/Index', [
            'rows' => $rows,
            'filters' => [
                'q' => $q,
                'status' => $status,
                'sport' => $sport,
                'class_id' => $classId ?: '',
            ],
            'classes' => $classesQuery->get(['id', 'name']),
            'stats' => [
                'active' => (clone $statsQuery)->where('status', 'active')->count(),
                'trial' => (clone $statsQuery)->where('status', 'trial')->count(),
                'inactive' => (clone $statsQuery)->where('status', 'inactive')->count(),
            ],
            'license_usage' => $licenseUsage,
            'healthNoticeRows' => ($isDoctor || $isFamily) ? [] : $healthNoticeRows,
            'pendingApplications' => ($isDoctor || $isFamily) ? [] : $pendingApplications,
            'pendingDocuments' => ! $isFamily && Roles::canReviewAthleteDocuments($isPlatformAdmin, $clubRole)
                ? AthleteDocument::query()->withoutGlobalScopes()
                    ->where('club_id', $this->clubId($request))
                    ->where('status', AthleteDocument::STATUS_PENDING)
                    ->count()
                : 0,
            'capabilities' => [
                'isDoctor' => $isDoctor,
                'isCoach' => $isCoach,
                'canAmka' => $canAmka,
                'canBulkEdit' => $canBulkEdit,
                'canImportExport' => ! $isDoctor && ($isPlatformAdmin || in_array($clubRole, [Roles::ADMIN, Roles::SECRETARIAT], true)),
                'canManageJoinForms' => $canManageJoinForms,
                'canCreate' => ! $isDoctor && ! $isFamily,
            ],
        ]);
    }

    public function bulkUpdate(Request $request): RedirectResponse
    {
        abort_unless(
            Roles::canBulkEditAthletes((bool) $request->user()?->is_platform_admin),
            403,
            'Η μαζική αλλαγή αθλητών είναι διαθέσιμη μόνο σε διαχειριστή πλατφόρμας.',
        );

        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'uuid',
            'status' => 'nullable|in:active,inactive,trial',
            'sport' => 'nullable|string|max:120',
            'gender' => 'nullable|in:male,female,other',
            'class_id' => 'nullable|string',
            'health_card' => 'nullable|in:0,1,true,false',
        ]);

        $clubId = $this->clubId($request);
        $athletes = Athlete::query()
            ->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->whereIn('id', $data['ids'])
            ->get();

        foreach ($athletes as $athlete) {
            $patch = [];
            if (! empty($data['status'])) {
                $patch['status'] = $data['status'];
            }
            if (array_key_exists('sport', $data) && $data['sport'] !== null && $data['sport'] !== '') {
                $patch['sport'] = $data['sport'];
            }
            if (! empty($data['gender'])) {
                $patch['gender'] = $data['gender'];
            }
            if (array_key_exists('health_card', $data) && $data['health_card'] !== null && $data['health_card'] !== '') {
                $patch['health_card'] = filter_var($data['health_card'], FILTER_VALIDATE_BOOLEAN);
            }
            if ($patch !== []) {
                $athlete->update($patch);
            }

            if (! empty($data['class_id']) && $data['class_id'] !== 'none') {
                $athlete->classes()->syncWithoutDetaching([
                    $data['class_id'] => ['is_primary' => false],
                ]);
            } elseif (($data['class_id'] ?? null) === 'none') {
                $athlete->classes()->detach();
            }
        }

        $bits = [];
        if (! empty($data['status'])) {
            $bits[] = 'status='.$data['status'];
        }
        if (! empty($data['sport'])) {
            $bits[] = 'sport='.$data['sport'];
        }
        if (! empty($data['gender'])) {
            $bits[] = 'gender='.$data['gender'];
        }
        if (array_key_exists('health_card', $data) && $data['health_card'] !== null && $data['health_card'] !== '') {
            $bits[] = 'health_card='.(filter_var($data['health_card'], FILTER_VALIDATE_BOOLEAN) ? 'ναι' : 'όχι');
        }
        if (array_key_exists('class_id', $data) && $data['class_id'] !== null && $data['class_id'] !== '') {
            $bits[] = 'class_id='.$data['class_id'];
        }

        app(ClubActivityLogger::class)->record(
            $clubId,
            'athlete.bulk_update',
            'Μαζική ενημέρωση αθλητών',
            $athletes->count().' αθλητές · '.(implode(' · ', $bits) ?: 'χωρίς πεδία'),
            'athlete',
            null,
            [
                'ids' => $athletes->pluck('id')->values()->all(),
                'fields' => $bits,
            ],
        );

        return back()->with('success', 'Μαζική αλλαγή: ενημερώθηκαν '.$athletes->count().' αθλητές.');
    }

    public function approveApplication(Request $request, string $id): RedirectResponse
    {
        $clubId = $this->clubId($request);
        $app = RegistrationApplication::query()
            ->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->findOrFail($id);

        $force = $request->boolean('force');
        $snapshot = is_array($app->form_snapshot) ? $app->form_snapshot : [];
        $conflicts = $this->registrationIdentityConflicts($clubId, $app, $snapshot);
        if ($conflicts !== [] && ! $force) {
            throw ValidationException::withMessages([
                'force' => $conflicts[0],
                'requires_force' => true,
                'conflicts' => $conflicts,
            ]);
        }

        $status = ($app->type === 'trial') ? 'trial' : 'active';

        $athlete = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $clubId,
            'first_name' => $app->first_name,
            'last_name' => $app->last_name,
            'email' => $app->email,
            'phone' => $app->phone,
            'guardian_name' => $snapshot['guardian_name'] ?? $snapshot['guardianName'] ?? null,
            'guardian_phone' => $snapshot['guardian_phone'] ?? $snapshot['guardianPhone'] ?? $app->phone,
            'status' => $status,
            'sport' => $snapshot['sport'] ?? null,
            'gdpr_consent' => $app->gdpr_accepted ? 'accepted' : 'pending',
            'meta' => [
                'registration_application_id' => $app->id,
                'registration_form_snapshot' => $snapshot,
            ],
        ]);

        $classId = $snapshot['class_id'] ?? $snapshot['classId'] ?? null;
        if (is_string($classId) && $classId !== '') {
            $ownsClass = AcademyClass::query()->withoutGlobalScopes()
                ->where('club_id', $clubId)
                ->whereKey($classId)
                ->exists();
            if ($ownsClass) {
                $athlete->classes()->syncWithoutDetaching([
                    $classId => ['is_primary' => true],
                ]);
            }
        }

        $app->update(['status' => 'approved']);

        $this->logChange($request, $athlete, 'created', null, 'Έγκριση αίτησης εγγραφής');

        $name = trim($athlete->last_name.' '.$athlete->first_name);
        app(ClubActivityLogger::class)->record(
            $clubId,
            'registration.approve',
            'Ενέκρινε αίτηση εγγραφής',
            $name.' · αίτηση #'.$app->id.($force ? ' · με force' : ''),
            'registration',
            (string) $app->id,
            ['athlete_id' => $athlete->id, 'force' => $force],
        );

        return redirect()
            ->route('admin.athletes.show', $athlete->id)
            ->with('success', 'Η αίτηση εγκρίθηκε και καταχωρήθηκε στους αθλητές.');
    }

    public function updateApplication(Request $request, string $id): RedirectResponse
    {
        $clubId = $this->clubId($request);
        $app = RegistrationApplication::query()
            ->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->findOrFail($id);

        $data = $request->validate([
            'first_name' => 'required|string|max:120',
            'last_name' => 'required|string|max:120',
            'email' => 'nullable|email|max:190',
            'phone' => 'nullable|string|max:40',
            'guardian_name' => 'nullable|string|max:160',
            'guardian_phone' => 'nullable|string|max:40',
            'class_id' => 'nullable|uuid',
            'type' => 'nullable|in:full,trial,waitlist',
            'notes' => 'nullable|string|max:2000',
        ]);

        $snapshot = is_array($app->form_snapshot) ? $app->form_snapshot : [];
        $snapshot['guardian_name'] = $data['guardian_name'] ?? null;
        $snapshot['guardianName'] = $data['guardian_name'] ?? null;
        $snapshot['guardian_phone'] = $data['guardian_phone'] ?? null;
        $snapshot['guardianPhone'] = $data['guardian_phone'] ?? null;
        $snapshot['class_id'] = $data['class_id'] ?? null;
        $snapshot['classId'] = $data['class_id'] ?? null;
        $snapshot['notes'] = $data['notes'] ?? null;

        $app->fill([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? ($data['guardian_phone'] ?? $app->phone),
            'type' => $data['type'] ?? $app->type,
            'form_snapshot' => $snapshot,
        ])->save();

        return back()->with('success', 'Η αίτηση ενημερώθηκε.');
    }

    public function remindHealthCards(Request $request): RedirectResponse
    {
        $clubId = $this->clubId($request);
        $today = Carbon::today();
        $soon = $today->copy()->addDays(30);

        $athletes = $this->clubQuery(Athlete::class, $request)
            ->whereNotNull('health_card_expires')
            ->whereDate('health_card_expires', '<=', $soon)
            ->orderBy('health_card_expires')
            ->limit(200)
            ->get(['id', 'first_name', 'last_name', 'email', 'phone', 'guardian_phone', 'meta', 'health_card_expires']);

        $recipients = [];
        foreach ($athletes as $athlete) {
            $email = $this->resolveNotifyEmail($athlete);
            if (! $email) {
                continue;
            }
            $expires = optional($athlete->health_card_expires)->format('Y-m-d');
            $recipients[] = [
                'athlete_id' => $athlete->id,
                'name' => trim($athlete->last_name.' '.$athlete->first_name),
                'email' => $email,
                'expires' => $expires ?: '',
                'status' => $athlete->health_card_expires && $athlete->health_card_expires->lt($today) ? 'expired' : 'soon',
            ];
        }

        if ($recipients === []) {
            return back()->with('success', 'Δεν υπάρχουν λήξεις καρτών με email προς υπενθύμιση.');
        }

        $clubName = (string) (Club::query()->whereKey($clubId)->value('name') ?: 'TeamSuite');
        $staffEmails = $request->user()?->email
            ? [(string) $request->user()->email]
            : [];

        SendHealthCardNoticeEmailsJob::dispatch($clubId, $clubName, $recipients, $staffEmails);

        $count = count($recipients);

        return back()->with(
            'success',
            "Υπενθυμίσεις καρτών: στάλθηκαν στην ουρά για {$count} αθλητές (το πολύ μία φορά την ημέρα ανά αθλητή).",
        );
    }

    public function rejectApplication(Request $request, string $id): RedirectResponse
    {
        $clubId = $this->clubId($request);
        $app = RegistrationApplication::query()
            ->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->findOrFail($id);

        $app->update(['status' => 'rejected']);

        return back()->with('success', 'Η αίτηση απορρίφθηκε.');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->assertCanMutateAthletes($request);

        $data = $request->validate([
            'first_name' => 'required|string|max:120',
            'last_name' => 'required|string|max:120',
            'email' => 'nullable|email|max:190',
            'phone' => 'nullable|string|max:40',
            'status' => 'required|in:active,inactive,trial',
            'monthly_fee' => 'nullable|numeric|min:0',
            'sport' => 'nullable|string|max:120',
        ]);

        $athlete = Athlete::query()->withoutGlobalScopes()->create([
            ...$data,
            'club_id' => $this->clubId($request),
            'id' => (string) Str::uuid(),
            'gdpr_consent' => 'pending',
        ]);

        $this->logChange($request, $athlete, 'created', null, $athlete->first_name.' '.$athlete->last_name);

        $name = trim($athlete->last_name.' '.$athlete->first_name);
        app(ClubActivityLogger::class)->record(
            $athlete->club_id,
            'athlete.create',
            'Δημιούργησε αθλητή',
            $name.($athlete->sport ? ' · '.$athlete->sport : '').' · κατάσταση '.$athlete->status,
            'athlete',
            $athlete->id,
        );

        return redirect()
            ->route('admin.athletes.show', $athlete->id)
            ->with('success', 'Ο αθλητής δημιουργήθηκε.');
    }

    public function show(Request $request, string $id, AmkaService $amka, AthleteSeasonLedger $seasonLedger): Response
    {
        $athlete = $this->clubQuery(Athlete::class, $request)
            ->with(['classes:id,name'])
            ->findOrFail($id);

        $allowedClassIds = $this->coachClassIds($request);
        if ($allowedClassIds !== null) {
            $athleteClassIds = $athlete->classes->pluck('id')->map(fn ($classId) => (string) $classId)->all();
            abort_unless(array_intersect($athleteClassIds, $allowedClassIds) !== [], 404);
        }

        $familyAthleteIds = FamilyRoleAccess::athleteIds($request);
        $isFamily = $familyAthleteIds !== null;
        if ($isFamily) {
            abort_unless(in_array((string) $athlete->id, $familyAthleteIds, true), 404);
        }

        $canAmka = $this->canAccessAmka($request);
        $seasonStart = $seasonLedger->resolveSeasonStart(
            $request->query('season_start', $seasonLedger->currentSeasonStart()),
        );
        $feeSeason = $seasonLedger->forAthlete($athlete->club_id, $athlete->id, $seasonStart);

        $attendances = Attendance::query()->withoutGlobalScopes()
            ->where('club_id', $athlete->club_id)
            ->where('athlete_id', $athlete->id)
            ->latest('attended_on')
            ->limit(40)
            ->get(['id', 'status', 'attended_on']);

        $attendanceTotals = [
            'present' => Attendance::query()->withoutGlobalScopes()
                ->where('athlete_id', $athlete->id)->where('status', 'present')->count(),
            'absent' => Attendance::query()->withoutGlobalScopes()
                ->where('athlete_id', $athlete->id)->where('status', 'absent')->count(),
            'total' => Attendance::query()->withoutGlobalScopes()
                ->where('athlete_id', $athlete->id)->count(),
        ];

        $progress = ProgressReport::query()->withoutGlobalScopes()
            ->where('athlete_id', $athlete->id)
            ->latest('report_date')
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(fn (ProgressReport $report) => ProgressRating::toArray($report))
            ->values();

        $history = AthleteChangeLog::query()->withoutGlobalScopes()
            ->where('athlete_id', $athlete->id)
            ->latest()
            ->limit(80)
            ->get(['id', 'field', 'old_value', 'new_value', 'created_at']);

        $announcements = Announcement::query()
            ->withoutGlobalScope(ClubScope::class)
            ->where('club_id', $athlete->club_id)
            ->latest('published_at')
            ->limit(40)
            ->get();
        if ($isFamily) {
            $user = $request->user();
            $linkedIds = $familyAthleteIds;
            $linkedClassIds = $athlete->classes->pluck('id')->map(fn ($classId) => (string) $classId)->all();
            $announcements = $announcements
                ->filter(function (Announcement $announcement) use ($user, $athlete, $linkedIds, $linkedClassIds) {
                    if (FamilyRoleAccess::role($request) === Roles::ATHLETE) {
                        return $announcement->isVisibleToAthlete((string) $athlete->id, $athlete->email, $linkedClassIds);
                    }

                    return $announcement->isVisibleToParent(
                        (string) $user?->id,
                        $user?->email,
                        $linkedIds,
                        $linkedClassIds,
                    );
                })
                ->take(20)
                ->values();
        } else {
            $announcements = $announcements->take(20)->values();
        }
        $announcements = $announcements->map(fn (Announcement $announcement) => [
            'id' => $announcement->id,
            'title' => $announcement->title,
            'body' => $announcement->body,
            'published_at' => optional($announcement->published_at)->toIso8601String(),
        ])->values();

        $classes = $this->clubQuery(AcademyClass::class, $request)
            ->when($isFamily, function ($builder) use ($request) {
                $familyClassIds = FamilyRoleAccess::scopedClassIds($request) ?? [];
                $builder->whereIn('id', $familyClassIds ?: ['']);
            })
            ->orderBy('name')
            ->get(['id', 'name']);

        $sports = $this->clubQuery(Sport::class, $request)
            ->orderBy('name')
            ->pluck('name')
            ->filter()
            ->values();

        $associations = $this->clubQuery(Association::class, $request)
            ->orderBy('name')
            ->pluck('name')
            ->filter()
            ->values();

        $sizeChart = $this->clubQuery(SizeChart::class, $request)->first();
        $chart = is_array($sizeChart?->chart) ? $sizeChart->chart : [];
        $sizes = collect([
            ...($chart['kids'] ?? []),
            ...($chart['men'] ?? []),
            ...($chart['women'] ?? []),
            ...(is_array($chart) && array_is_list($chart) ? $chart : []),
        ])->map(fn ($s) => trim((string) $s))->filter()->unique()->values();

        $clothingPackages = $this->clubQuery(ClothingPackage::class, $request)
            ->orderBy('name')
            ->get(['id', 'name']);

        $neighbors = $this->clubQuery(Athlete::class, $request)
            ->when($isFamily, fn ($builder) => $builder->whereIn('id', $familyAthleteIds ?: ['']))
            ->orderBy('last_name')->orderBy('first_name')
            ->pluck('id');
        $idx = $neighbors->search($athlete->id);
        $prevId = $idx !== false && $idx > 0 ? $neighbors[$idx - 1] : null;
        $nextId = $idx !== false && $idx < $neighbors->count() - 1 ? $neighbors[$idx + 1] : null;

        $profile = $athlete->toProfileArray($canAmka);
        $profile['clothing_package_ids'] = ClothingPackageIds::resolve(
            (array) ($profile['clothing_package_ids'] ?? []),
            $athlete->club_id,
        );

        return Inertia::render('Admin/Athletes/Show', [
            'athlete' => $profile,
            'canAmka' => $canAmka,
            'classes' => $classes,
            'sportOptions' => $sports,
            'associationOptions' => $associations,
            'sizeOptions' => $sizes,
            'clothingPackages' => $clothingPackages,
            'feeSeason' => $feeSeason,
            'attendances' => $attendances,
            'attendanceTotals' => $attendanceTotals,
            'progressReports' => $progress,
            'progressSkillLabels' => ProgressRating::skillLabels(),
            'changeLogs' => $history,
            'announcements' => $announcements,
            'prevId' => $prevId,
            'nextId' => $nextId,
            'balance' => [
                'charges' => (float) AthleteTransaction::query()->withoutGlobalScopes()
                    ->where('athlete_id', $athlete->id)->where('type', 'charge')->sum('amount'),
                'payments' => (float) AthleteTransaction::query()->withoutGlobalScopes()
                    ->where('athlete_id', $athlete->id)->where('type', 'payment')->sum('amount'),
            ],
            'lastPayment' => ($lastPayment = AthleteTransaction::query()->withoutGlobalScopes()
                ->where('athlete_id', $athlete->id)
                ->where('type', 'payment')
                ->latest()
                ->first(['amount', 'created_at', 'payment_method']))
                ? [
                    'amount' => (float) $lastPayment->amount,
                    'created_at' => optional($lastPayment->created_at)->toIso8601String(),
                    'payment_method' => $lastPayment->payment_method,
                ]
                : null,
            'nextTraining' => ($nextTraining = Training::query()->withoutGlobalScopes()
                ->where('club_id', $athlete->club_id)
                ->where('starts_at', '>=', now())
                ->when(
                    $athlete->classes->isNotEmpty(),
                    fn ($q) => $q->whereIn('academy_class_id', $athlete->classes->pluck('id')),
                )
                ->orderBy('starts_at')
                ->first(['id', 'title', 'starts_at', 'academy_class_id']))
                ? [
                    'id' => $nextTraining->id,
                    'title' => $nextTraining->title,
                    'starts_at' => optional($nextTraining->starts_at)->toIso8601String(),
                    'academy_class_id' => $nextTraining->academy_class_id,
                ]
                : null,
            'joinUrl' => ($slug = Club::query()->whereKey($athlete->club_id)->value('slug'))
                ? url('/join/'.$slug)
                : null,
            'documents' => AthleteDocument::query()->withoutGlobalScopes()
                ->where('club_id', $athlete->club_id)
                ->where('athlete_id', $athlete->id)
                ->orderByDesc('created_at')
                ->get()
                ->map(fn (AthleteDocument $document) => $document->toPortalArray())
                ->values(),
            'canReviewDocuments' => ! $isFamily && Roles::canReviewAthleteDocuments(
                (bool) $request->user()?->is_platform_admin,
                $request->user()?->roleInClub($request->attributes->get('currentClub') ?? $request->user()?->activeClub),
            ),
            'canManage' => ! $isFamily,
        ]);
    }

    public function recordTabView(Request $request, string $id): RedirectResponse|\Illuminate\Http\Response
    {
        $athlete = $this->clubQuery(Athlete::class, $request)->findOrFail($id);
        $familyAthleteIds = FamilyRoleAccess::athleteIds($request);
        if ($familyAthleteIds !== null) {
            abort_unless(in_array((string) $athlete->id, $familyAthleteIds, true), 404);
        }
        $data = $request->validate([
            'tab' => ['required', 'in:identity,health'],
        ]);

        $tabLabel = $data['tab'] === 'identity' ? 'ΑΜΚΑ' : 'Υγεία';
        $name = trim($athlete->last_name.' '.$athlete->first_name);
        $recent = ClubActivityLog::query()
            ->where('club_id', $athlete->club_id)
            ->where('user_id', $request->user()?->id)
            ->where('action', 'athlete.view')
            ->where('subject_id', $athlete->id)
            ->where('occurred_at', '>=', now()->subMinute())
            ->latest('occurred_at')
            ->first();

        if (! $recent || (($recent->meta['tab'] ?? '') !== $data['tab'])) {
            app(ClubActivityLogger::class)->record(
                $athlete->club_id,
                'athlete.view',
                $data['tab'] === 'identity' ? 'Άνοιξε καρτέλα ΑΜΚΑ' : 'Άνοιξε καρτέλα υγείας',
                'Άνοιξε την καρτέλα του αθλητή '.$name.', ενότητα '.$tabLabel.'.',
                'athlete',
                $athlete->id,
                [
                    'kind' => 'read',
                    'tab' => $data['tab'],
                    'result' => 'Η προβολή καταγράφηκε.',
                ],
            );
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->noContent();
        }

        return back();
    }

    public function update(Request $request, string $id, AmkaService $amka): RedirectResponse
    {
        $athlete = $this->clubQuery(Athlete::class, $request)->findOrFail($id);

        if ($request->exists('clothing_package_ids')) {
            $request->merge([
                'clothing_package_ids' => ClothingPackageIds::resolve(
                    (array) $request->input('clothing_package_ids', []),
                    $athlete->club_id,
                ),
            ]);
        }

        $data = $request->validate([
            'first_name' => 'required|string|max:120',
            'last_name' => 'required|string|max:120',
            'email' => 'nullable|email|max:190',
            'phone' => 'nullable|string|max:40',
            'birth_date' => 'nullable|date',
            'status' => 'required|in:active,inactive,trial',
            'monthly_fee' => 'nullable|numeric|min:0',
            'gender' => 'nullable|string|max:16',
            'guardian_name' => 'nullable|string|max:160',
            'guardian_phone' => 'nullable|string|max:40',
            'sport' => 'nullable|string|max:120',
            'health_card' => 'boolean',
            'health_card_expires' => 'nullable|date',
            'gdpr_consent' => 'nullable|in:full,pending,locked',
            'amka' => 'nullable|string|max:20',
            'clear_amka' => 'boolean',
            'class_ids' => 'nullable|array',
            'class_ids.*' => 'uuid',
            'primary_class_id' => 'nullable|uuid',
            // meta / extended
            'adt' => 'nullable|string|max:40',
            'father_first_name' => 'nullable|string|max:120',
            'mother_first_name' => 'nullable|string|max:120',
            'father_email' => 'nullable|email|max:190',
            'mother_email' => 'nullable|email|max:190',
            'preferred_parent_email' => ['nullable', 'string', 'max:80', 'regex:/^(father|mother|both|athlete)([,\s]+(father|mother|athlete))*$/'],
            'mother_phone' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:255',
            'postal_code' => 'nullable|string|max:20',
            'city' => 'nullable|string|max:120',
            'county' => 'nullable|string|max:120',
            'registration_number' => 'nullable|string|max:80',
            'club_name' => 'nullable|string|max:160',
            'sports' => 'nullable|array',
            'uniform_received' => 'boolean',
            'uniform_size' => 'nullable|string|max:40',
            'clothing_package_ids' => 'nullable|array',
            'clothing_package_ids.*' => 'uuid',
            'upgraded_package_received' => 'boolean',
            'blood_type' => 'nullable|string|max:8',
            'allergies' => 'nullable|string|max:2000',
            'chronic_conditions' => 'nullable|string|max:2000',
            'medication' => 'nullable|string|max:2000',
            'doctor_name' => 'nullable|string|max:160',
            'doctor_phone' => 'nullable|string|max:40',
            'emergency_name' => 'nullable|string|max:160',
            'emergency_phone' => 'nullable|string|max:40',
            'emergency_relation' => 'nullable|string|max:80',
            'registration_expires' => 'nullable|date',
            'auto_renewal' => 'boolean',
            'consent_expires' => 'nullable|date',
            'comments' => 'nullable|string|max:5000',
            'photo_url' => 'nullable|string|max:500',
            'gdpr_items' => 'nullable|array',
            'registration_charge' => 'boolean',
            'monthly_charge' => 'boolean',
            'custom_charge' => 'boolean',
            'season_ticket' => 'boolean',
            'subscription_discount' => 'boolean',
            'discount_amount' => 'nullable|numeric|min:0',
            'discount_reason' => 'nullable|string|max:255',
            'jersey_number' => 'nullable|string|max:20',
            'position' => 'nullable|string|max:80',
            'athletic_level' => 'nullable|string|max:80',
            'place_of_birth' => 'nullable|string|max:120',
            'nationality' => 'nullable|string|max:80',
        ]);

        $data = GreekGivenName::migrateGuardianNameIntoParentFields($data);
        // Το πεδίο «Όνομα κηδεμόνα» αφαιρέθηκε από τη φόρμα· καθαρίζουμε τυχόν υπόλοιπο.
        if (($data['guardian_name'] ?? null) === '' || ($data['guardian_name'] ?? null) === null) {
            $data['guardian_name'] = null;
        }

        $before = $athlete->only([
            'first_name',
            'last_name',
            'status',
            'email',
            'phone',
            'sport',
            'birth_date',
            'monthly_fee',
            'gender',
            'health_card',
            'health_card_expires',
            'gdpr_consent',
            'guardian_phone',
        ]);
        $beforeMeta = is_array($athlete->meta) ? $athlete->meta : [];
        $amkaWasSet = filled($athlete->amka_encrypted);

        DB::transaction(function () use ($request, $athlete, $data, $amka) {
            $athlete->fill([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'birth_date' => $data['birth_date'] ?? null,
                'status' => $data['status'],
                'monthly_fee' => $data['monthly_fee'] ?? 0,
                'gender' => $data['gender'] ?? null,
                'guardian_name' => $data['guardian_name'] ?? null,
                'guardian_phone' => $data['guardian_phone'] ?? null,
                'sport' => $data['sport'] ?? null,
                'health_card' => filter_var($data['health_card'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'health_card_expires' => $data['health_card_expires'] ?? null,
                'gdpr_consent' => $data['gdpr_consent'] ?? $athlete->gdpr_consent,
            ]);

            $meta = [];
            foreach (Athlete::META_KEYS as $key) {
                if (array_key_exists($key, $data)) {
                    $meta[$key] = $data[$key];
                }
            }
            if (isset($data['class_ids'])) {
                $meta['class_ids'] = $data['class_ids'];
            }
            if (array_key_exists('primary_class_id', $data)) {
                $meta['primary_class_id'] = $data['primary_class_id'];
            }
            $athlete->mergeMeta($meta);
            $athlete->save();

            if (! empty($data['clear_amka']) && $this->canAccessAmka($request)) {
                $amka->storeOnAthlete($athlete, null, $request->user());
            } elseif ($this->canAccessAmka($request) && array_key_exists('amka', $data) && $data['amka'] !== null && $data['amka'] !== '' && $data['amka'] !== '********') {
                $amka->storeOnAthlete($athlete, $data['amka'], $request->user());
            }

            if (isset($data['class_ids']) && is_array($data['class_ids'])) {
                $sync = [];
                foreach ($data['class_ids'] as $cid) {
                    $sync[$cid] = [
                        'is_primary' => ($data['primary_class_id'] ?? null) === $cid,
                    ];
                }
                $athlete->classes()->sync($sync);
            }
        });

        $athlete->refresh();
        $narrator = app(ClubActivityNarrator::class);
        $rows = [];
        foreach ($before as $field => $old) {
            $new = $athlete->{$field};
            if ((string) $old !== (string) $new) {
                $this->logChange($request, $athlete, $field, (string) $old, (string) $new);
                $rows[] = [
                    'field' => $field,
                    'label' => $narrator->label($field),
                    'before' => $narrator->displayValue($field, $old),
                    'after' => $narrator->displayValue($field, $new),
                ];
            }
        }

        $afterMeta = is_array($athlete->meta) ? $athlete->meta : [];
        foreach (['allergies', 'chronic_conditions', 'medication', 'blood_type', 'doctor_name', 'doctor_phone'] as $field) {
            if ((string) ($beforeMeta[$field] ?? '') !== (string) ($afterMeta[$field] ?? '')) {
                $this->logChange($request, $athlete, $field, 'changed', 'changed');
                $rows[] = [
                    'field' => $field,
                    'label' => $narrator->label($field),
                    'before' => 'Κρυφό',
                    'after' => 'Άλλαξε',
                ];
            }
        }

        $amkaChanged = $amkaWasSet !== filled($athlete->amka_encrypted)
            || (! empty($data['clear_amka']))
            || (array_key_exists('amka', $data) && filled($data['amka']) && $data['amka'] !== '********');
        if ($amkaChanged && $this->canAccessAmka($request)) {
            $rows[] = [
                'field' => 'amka',
                'label' => 'ΑΜΚΑ',
                'before' => 'Κρυφό',
                'after' => 'Άλλαξε',
            ];
        }

        if ($rows !== []) {
            $name = trim($athlete->last_name.' '.$athlete->first_name);
            app(ClubActivityLogger::class)->record(
                $athlete->club_id,
                'athlete.update',
                'Ενημέρωσε στοιχείο αθλητή',
                $narrator->sentence($name, $rows),
                'athlete',
                $athlete->id,
                [
                    'kind' => 'change',
                    'result' => 'Η αποθήκευση ολοκληρώθηκε.',
                    'changes' => $rows,
                    'fields' => array_column($rows, 'field'),
                ],
            );
        }

        return redirect()
            ->route('admin.athletes.show', $athlete->id)
            ->with('success', 'Το προφίλ αποθηκεύτηκε.');
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        $athlete = $this->clubQuery(Athlete::class, $request)->findOrFail($id);
        $name = trim($athlete->last_name.' '.$athlete->first_name);
        $clubId = $athlete->club_id;
        $athleteId = $athlete->id;
        $athlete->delete();

        app(ClubActivityLogger::class)->record(
            $clubId,
            'athlete.delete',
            'Διέγραψε αθλητή',
            $name !== '' ? $name : $athleteId,
            'athlete',
            $athleteId,
        );

        return redirect()
            ->route('admin.athletes.index')
            ->with('success', 'Ο αθλητής διαγράφηκε.');
    }

    public function storeProgress(Request $request, string $id): RedirectResponse
    {
        $athlete = $this->clubQuery(Athlete::class, $request)->findOrFail($id);
        $data = $request->validate([
            'report_date' => 'nullable|date',
            'body' => 'nullable|string|max:5000',
            'rating' => 'nullable|integer|min:1|max:5',
            'title' => 'nullable|string|max:200',
            'skills' => 'nullable|array',
            'skills.technique' => 'nullable|integer|min:1|max:5',
            'skills.physical' => 'nullable|integer|min:1|max:5',
            'skills.tactical' => 'nullable|integer|min:1|max:5',
            'skills.attitude' => 'nullable|integer|min:1|max:5',
            'skills.effort' => 'nullable|integer|min:1|max:5',
            'visible_to_family' => ['sometimes', 'nullable'],
        ]);

        $skills = ProgressRating::normalizeSkills(
            is_array($data['skills'] ?? null) ? $data['skills'] : []
        );
        $body = trim((string) ($data['body'] ?? ''));
        $rating = isset($data['rating']) ? (int) $data['rating'] : null;
        if ($rating === null && $skills !== []) {
            $avg = ProgressRating::averageSkill($skills);
            $rating = $avg !== null ? (int) round($avg) : null;
        }

        abort_if(
            $body === '' && $rating === null && $skills === [],
            422,
            'Συμπληρώστε βαθμό, δεξιότητες ή σχόλια.',
        );

        $user = $request->user();
        $coach = $user
            ? Coach::query()->withoutGlobalScopes()
                ->where('club_id', $athlete->club_id)
                ->where('user_id', $user->id)
                ->first()
            : null;

        $author = $coach
            ? trim(($coach->last_name ?? '').' '.($coach->first_name ?? ''))
            : (string) ($user?->name ?? '');

        ProgressReport::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $athlete->club_id,
            'athlete_id' => $athlete->id,
            'coach_id' => $coach?->id,
            'report_date' => $data['report_date'] ?? now()->toDateString(),
            'body' => $body !== '' ? $body : null,
            'meta' => [
                'rating' => $rating,
                'title' => $data['title'] ?? null,
                'skills' => $skills,
                'author' => $author !== '' ? $author : null,
                'visible_to_family' => $request->boolean('visible_to_family', true),
            ],
        ]);

        return back()->with('success', 'Η αξιολόγηση προόδου αποθηκεύτηκε.');
    }

    public function destroyProgress(Request $request, string $id, string $progressId): RedirectResponse
    {
        $athlete = $this->clubQuery(Athlete::class, $request)->findOrFail($id);
        $report = ProgressReport::query()->withoutGlobalScopes()
            ->where('club_id', $athlete->club_id)
            ->where('athlete_id', $athlete->id)
            ->where('id', $progressId)
            ->firstOrFail();
        $report->delete();

        return back()->with('success', 'Η αναφορά διαγράφηκε.');
    }

    public function export(Request $request, AthleteCsvService $csv): StreamedResponse
    {
        $this->assertCanImportExportAthletes($request);

        $status = $this->athleteListStatus($request);
        $query = $this->clubQuery(Athlete::class, $request)->orderBy('last_name')->orderBy('first_name');
        if (in_array($status, ['active', 'inactive', 'trial'], true)) {
            $query->where('status', $status);
        }

        $content = $csv->export($query->get());

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, 'athletes-'.now()->format('Y-m-d').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function import(Request $request, AthleteCsvService $csv): RedirectResponse
    {
        $this->assertCanImportExportAthletes($request);

        $request->validate([
            'file' => 'required|file|mimes:csv,txt,text/csv|max:5120',
        ]);

        $club = $request->attributes->get('currentClub') ?? $request->user()?->activeClub;
        $usage = $this->licenseUsageForClub($club instanceof Club ? $club : null);
        if (($usage['full'] ?? false) === true) {
            return redirect()
                ->route('admin.athletes.index')
                ->with(
                    'error',
                    'Το όριο αδειών αθλητών έχει συμπληρωθεί ('
                    .($usage['active'] ?? 0).'/'.($usage['cap'] ?? '—')
                    .'). Απελευθερώστε θέσεις ή αναβαθμίστε την άδεια πριν την εισαγωγή.'
                );
        }

        $result = $csv->import($this->clubId($request), $request->file('file'));

        $msg = "Εισαγωγή: {$result['created']} νέοι, {$result['updated']} ενημερώσεις";
        if ($result['skipped'] > 0) {
            $msg .= ", {$result['skipped']} παραλείψεις";
        }
        if (($usage['remaining'] ?? null) !== null && ($result['created'] ?? 0) > ($usage['remaining'] ?? 0)) {
            $msg .= '. Προσοχή: μπορεί να υπερβείτε το όριο αδειών.';
        }

        return redirect()
            ->route('admin.athletes.index')
            ->with('success', $msg)
            ->with('import_errors', array_slice($result['errors'], 0, 20));
    }

    /**
     * @return array{active: int, cap: ?int, percent: ?int, remaining: ?int, full: bool}
     */
    private function licenseUsageForClub(?Club $club): array
    {
        if (! $club) {
            return [
                'active' => 0,
                'cap' => null,
                'percent' => null,
                'remaining' => null,
                'full' => false,
            ];
        }

        $club->loadMissing('licensePackage');
        $active = Athlete::query()->withoutGlobalScopes()
            ->where('club_id', $club->id)
            ->where('status', '!=', 'inactive')
            ->count();
        $cap = (int) ($club->licensePackage?->athlete_cap ?? 0);
        $hasCap = $cap > 0;

        return [
            'active' => $active,
            'cap' => $hasCap ? $cap : null,
            'percent' => $hasCap ? min(100, (int) round(($active / $cap) * 100)) : null,
            'remaining' => $hasCap ? max(0, $cap - $active) : null,
            'full' => $hasCap && $active >= $cap,
        ];
    }

    private function resolveNotifyEmail(Athlete $athlete): ?string
    {
        return PreferredNotifyEmail::resolvePrimary($athlete);
    }

    private function canAccessAmka(Request $request): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }

        $club = $request->attributes->get('currentClub') ?? $user->activeClub;

        return Roles::canAccessAmka(
            (bool) $user->is_platform_admin,
            $user->roleInClub($club),
        );
    }

    private function assertCanMutateAthletes(Request $request): void
    {
        $user = $request->user();
        $club = $request->attributes->get('currentClub') ?? $user?->activeClub;
        $role = $user?->roleInClub($club);
        abort_if(
            $role === Roles::DOCTOR && ! $user?->is_platform_admin,
            403,
            'Ο ιατρός έχει μόνο προβολή αθλητών.',
        );
    }

    private function assertCanImportExportAthletes(Request $request): void
    {
        $user = $request->user();
        $club = $request->attributes->get('currentClub') ?? $user?->activeClub;
        abort_unless(
            Roles::canManageRegistrationForms(
                (bool) $user?->is_platform_admin,
                $user?->roleInClub($club),
            ),
            403,
            'Η εισαγωγή/εξαγωγή αθλητών είναι διαθέσιμη μόνο σε διαχειριστή ή γραμματεία.',
        );
    }

    /**
     * @return list<string>|null null = not a coach (no class scope)
     */
    private function coachClassIds(Request $request): ?array
    {
        return CoachClassScope::classIdsForRequest($request);
    }

    private function registrationFormImageUrl(RegistrationApplication $app): ?string
    {
        $snapshot = is_array($app->form_snapshot) ? $app->form_snapshot : [];
        foreach (['formSnapshotUrl', 'form_snapshot_url', 'formImageUrl', 'form_image_url', 'joinFormImage'] as $key) {
            $value = $snapshot[$key] ?? null;
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        if (is_string($app->signature_path) && $app->signature_path !== '') {
            if (str_starts_with($app->signature_path, 'data:') || str_starts_with($app->signature_path, 'http')) {
                return $app->signature_path;
            }

            return Storage::disk('public')->url($app->signature_path);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return list<string>
     */
    private function registrationIdentityConflicts(string $clubId, RegistrationApplication $app, array $snapshot): array
    {
        $messages = [];
        $amka = app(AmkaService::class)->normalize((string) ($snapshot['amka'] ?? $snapshot['AMKA'] ?? ''));
        $fingerprint = app(AmkaService::class)->fingerprint($amka);
        if (is_string($fingerprint) && $fingerprint !== '') {
            $amkaHit = Athlete::query()->withoutGlobalScopes()
                ->where('club_id', $clubId)
                ->where('amka_fingerprint', $fingerprint)
                ->first(['id', 'first_name', 'last_name']);
            if ($amkaHit) {
                $messages[] = 'Υπάρχει ήδη αθλητής με ίδιο ΑΜΚΑ: '
                    .trim($amkaHit->last_name.' '.$amkaHit->first_name)
                    .'. Επιβεβαιώστε για συνέχεια.';
            }
        }

        $guardianPhone = preg_replace('/\D+/', '', (string) (
            $snapshot['guardian_phone']
            ?? $snapshot['guardianPhone']
            ?? $app->phone
            ?? ''
        ));
        if (is_string($guardianPhone) && strlen($guardianPhone) >= 8) {
            $phoneHit = Athlete::query()->withoutGlobalScopes()
                ->where('club_id', $clubId)
                ->where(function ($q) use ($guardianPhone) {
                    $q->where('guardian_phone', 'like', '%'.$guardianPhone.'%')
                        ->orWhere('phone', 'like', '%'.$guardianPhone.'%');
                })
                ->first(['id', 'first_name', 'last_name']);
            if ($phoneHit) {
                $messages[] = 'Πιθανό διπλότυπο: υπάρχει ήδη αθλητής «'
                    .trim($phoneHit->last_name.' '.$phoneHit->first_name)
                    .'» με ίδιο τηλ. γονέα. Επιβεβαιώστε για συνέχεια.';
            }
        }

        return $messages;
    }

    private function logChange(Request $request, Athlete $athlete, string $field, ?string $old, ?string $new): void
    {
        AthleteChangeLog::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $athlete->club_id,
            'athlete_id' => $athlete->id,
            'user_id' => $request->user()?->id,
            'field' => $field,
            'old_value' => $old,
            'new_value' => $new,
        ]);
    }

    private function athleteListStatus(Request $request): string
    {
        if (! $request->query->has('status')) {
            return 'active';
        }

        $status = (string) $request->query('status');
        if ($status === '' || $status === 'all') {
            return 'all';
        }

        return in_array($status, ['active', 'inactive', 'trial'], true) ? $status : 'active';
    }
}
