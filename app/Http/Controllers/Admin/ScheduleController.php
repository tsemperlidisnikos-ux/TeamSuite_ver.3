<?php

namespace App\Http\Controllers\Admin;

use App\Models\AcademyClass;
use App\Models\Facility;
use App\Models\ScheduleSlot;
use App\Models\Sport;
use App\Models\SportMatch;
use App\Models\Training;
use App\Services\Facilities\CourtConflictService;
use App\Support\CoachClassScope;
use App\Support\FamilyRoleAccess;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Response;

class ScheduleController extends ClubResourceController
{
    public function __construct(
        private readonly CourtConflictService $courtConflicts,
    ) {}

    protected function resourceKey(): string
    {
        return 'schedule';
    }

    public function index(Request $request): Response
    {
        $response = parent::index($request);
        $clubId = $this->clubId($request);
        $week = (string) $request->query('week', now()->toDateString());
        try {
            $monday = Carbon::parse($week)->startOfWeek(Carbon::MONDAY);
        } catch (\Throwable) {
            $monday = now()->startOfWeek(Carbon::MONDAY);
        }
        $sunday = $monday->copy()->endOfWeek(Carbon::SUNDAY);

        $allowedClassIds = FamilyRoleAccess::scopedClassIds($request);
        $coachSport = CoachClassScope::sportForRequest($request);
        $classes = AcademyClass::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->when($allowedClassIds !== null, function ($query) use ($allowedClassIds) {
                $query->whereIn('id', $allowedClassIds === [] ? ['00000000-0000-0000-0000-000000000000'] : $allowedClassIds);
            })
            ->orderBy('name')
            ->get(['id', 'name', 'sport', 'age_group']);
        $facilities = Facility::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->orderBy('name')
            ->get(['id', 'name']);
        $sports = Sport::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->orderBy('name')
            ->pluck('name')
            ->when($coachSport, fn ($names) => $names->filter(fn ($name) => CoachClassScope::sportsMatch((string) $name, $coachSport)))
            ->values();

        $slots = ScheduleSlot::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->when($allowedClassIds !== null, function ($query) use ($allowedClassIds) {
                $query->whereIn('academy_class_id', $allowedClassIds === [] ? ['00000000-0000-0000-0000-000000000000'] : $allowedClassIds);
            })
            ->orderBy('weekday')
            ->orderBy('starts_at')
            ->get();

        $trainings = Training::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->whereBetween('starts_at', [$monday->copy()->startOfDay(), $sunday->copy()->endOfDay()])
            ->where('status', '!=', 'cancelled')
            ->when($allowedClassIds !== null, function ($query) use ($allowedClassIds) {
                $query->whereIn('academy_class_id', $allowedClassIds === [] ? ['00000000-0000-0000-0000-000000000000'] : $allowedClassIds);
            })
            ->get();

        $matches = SportMatch::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->whereBetween('starts_at', [$monday->copy()->startOfDay(), $sunday->copy()->endOfDay()])
            ->when($allowedClassIds !== null, function ($query) use ($allowedClassIds, $coachSport) {
                $query->where(function ($inner) use ($allowedClassIds, $coachSport) {
                    $inner->whereIn('academy_class_id', $allowedClassIds === [] ? ['00000000-0000-0000-0000-000000000000'] : $allowedClassIds);
                    if ($coachSport) {
                        $inner->orWhere(function ($open) use ($coachSport) {
                            $open->whereNull('academy_class_id')->where('meta->sport', $coachSport);
                        });
                    }
                });
            })
            ->get();

        return $response->with([
            'classes' => $classes,
            'facilities' => $facilities,
            'sports' => $sports,
            'slots' => $slots->map(function (ScheduleSlot $slot) use ($classes, $facilities) {
                $class = $classes->firstWhere('id', $slot->academy_class_id);
                $facility = $facilities->firstWhere('id', $slot->facility_id);

                return [
                    'id' => $slot->id,
                    'academy_class_id' => $slot->academy_class_id,
                    'facility_id' => $slot->facility_id,
                    'weekday' => (int) $slot->weekday,
                    'starts_at' => substr((string) $slot->starts_at, 0, 5),
                    'ends_at' => substr((string) $slot->ends_at, 0, 5),
                    'title' => $slot->title,
                    'class_name' => $class?->name ?: $slot->title,
                    'sport' => $class?->sport,
                    'location' => $facility?->name ?: ($slot->title ?: ''),
                ];
            })->values(),
            'weekTrainings' => $trainings->map(function (Training $training) use ($classes, $facilities) {
                $class = $classes->firstWhere('id', $training->academy_class_id);
                $facility = $facilities->firstWhere('id', $training->facility_id);

                return [
                    'id' => $training->id,
                    'academy_class_id' => $training->academy_class_id,
                    'date' => optional($training->starts_at)->toDateString(),
                    'start_time' => optional($training->starts_at)->format('H:i'),
                    'end_time' => optional($training->ends_at)->format('H:i'),
                    'title' => $class?->name ? 'Προπόνηση · '.$class->name : ($training->title ?: 'Προπόνηση'),
                    'location' => $facility?->name ?: ($training->title ?: ''),
                    'sport' => $class?->sport,
                ];
            })->values(),
            'weekMatches' => $matches->map(function (SportMatch $match) {
                return [
                    'id' => $match->id,
                    'academy_class_id' => $match->academy_class_id,
                    'date' => optional($match->starts_at)->toDateString(),
                    'start_time' => optional($match->starts_at)->format('H:i') ?: '12:00',
                    'title' => 'Αγώνας vs '.$match->opponent,
                    'location' => $match->venue ?: '',
                    'sport' => is_array($match->meta) ? ($match->meta['sport'] ?? null) : null,
                ];
            })->values(),
            'weekStart' => $monday->toDateString(),
            'familyReadOnly' => FamilyRoleAccess::isFamily($request),
            'courtConflicts' => FamilyRoleAccess::isFamily($request)
                ? []
                : $this->courtConflicts->upcoming($clubId, $monday->copy()->startOfDay(), $sunday->copy()->endOfDay()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        FamilyRoleAccess::denyWrites($request);

        $payload = $this->validatedSlot($request);
        $this->courtConflicts->assertScheduleSlotAvailable(
            $this->clubId($request),
            $payload['facility_id'] ?? null,
            is_array($payload['meta'] ?? null) ? ($payload['meta']['location'] ?? $payload['title'] ?? null) : ($payload['title'] ?? null),
            (int) ($payload['weekday'] ?? 1),
            (string) ($payload['starts_at'] ?? '18:00'),
            (string) ($payload['ends_at'] ?? '19:30'),
        );
        $this->clubResourceStore($request, ScheduleSlot::class, $payload);

        return $this->redirectToIndex('admin.schedule', 'Η ώρα προστέθηκε στο πρόγραμμα.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        FamilyRoleAccess::denyWrites($request);

        $payload = $this->validatedSlot($request);
        $this->courtConflicts->assertScheduleSlotAvailable(
            $this->clubId($request),
            $payload['facility_id'] ?? null,
            is_array($payload['meta'] ?? null) ? ($payload['meta']['location'] ?? $payload['title'] ?? null) : ($payload['title'] ?? null),
            (int) ($payload['weekday'] ?? 1),
            (string) ($payload['starts_at'] ?? '18:00'),
            (string) ($payload['ends_at'] ?? '19:30'),
            $id,
        );
        $this->clubResourceUpdate($request, ScheduleSlot::class, $id, $payload);

        return $this->redirectToIndex('admin.schedule', 'Η ώρα ενημερώθηκε.');
    }

    public function generateTrainings(Request $request, CourtConflictService $courtConflicts): RedirectResponse
    {
        FamilyRoleAccess::denyWrites($request);

        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'days' => ['nullable', 'integer', 'min:1', 'max:14'],
        ]);

        $from = ! empty($data['from'])
            ? Carbon::parse($data['from'])->startOfDay()
            : now()->startOfDay();
        $days = (int) ($data['days'] ?? 7);
        $clubId = $this->clubId($request);

        $slots = $this->clubQuery(ScheduleSlot::class, $request)
            ->get(['id', 'academy_class_id', 'facility_id', 'weekday', 'starts_at', 'ends_at', 'title', 'meta']);
        $facilityNames = Facility::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->pluck('name', 'id');

        $created = 0;
        $skipped = 0;

        for ($i = 0; $i < $days; $i++) {
            $day = $from->copy()->addDays($i);
            $dow = $day->dayOfWeek;

            foreach ($slots->where('weekday', $dow) as $slot) {
                $startTime = $this->normalizeTime((string) $slot->starts_at) ?: '18:00';
                $endTime = $this->normalizeTime((string) $slot->ends_at);

                $startsAt = Carbon::parse($day->toDateString().' '.$startTime);
                $endsAt = $endTime
                    ? Carbon::parse($day->toDateString().' '.$endTime)
                    : $startsAt->copy()->addHour()->addMinutes(30);

                $title = $slot->title ?: 'Προπόνηση';

                $exists = $this->clubQuery(Training::class, $request)
                    ->where('starts_at', $startsAt)
                    ->where(function ($q) use ($slot, $title) {
                        if ($slot->academy_class_id) {
                            $q->where('academy_class_id', $slot->academy_class_id);
                        } else {
                            $q->where('title', $title);
                        }
                    })
                    ->exists();

                if ($exists) {
                    continue;
                }

                $slotMeta = is_array($slot->meta) ? $slot->meta : [];
                $location = $slot->facility_id
                    ? ($facilityNames[$slot->facility_id] ?? $title)
                    : ($slotMeta['location'] ?? $title);
                if ($courtConflicts->trainingWouldConflict(
                    $clubId,
                    $slot->facility_id,
                    is_string($location) ? $location : $title,
                    $startsAt,
                    $endsAt,
                )) {
                    $skipped++;

                    continue;
                }

                Training::query()->withoutGlobalScopes()->create([
                    'id' => (string) Str::uuid(),
                    'club_id' => $clubId,
                    'academy_class_id' => $slot->academy_class_id,
                    'facility_id' => $slot->facility_id,
                    'title' => $title,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'status' => 'scheduled',
                ]);
                $created++;
            }
        }

        $message = "Δημιουργήθηκαν {$created} προπονήσεις από το πρόγραμμα.";
        if ($skipped > 0) {
            $message .= " Παραλείφθηκαν {$skipped} λόγω σύγκρουσης με ενοικίαση.";
        }

        return redirect()
            ->route('admin.trainings.index')
            ->with('success', $message);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedSlot(Request $request): array
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:160'],
            'academy_class_id' => ['nullable', 'uuid'],
            'facility_id' => ['nullable', 'uuid'],
            'weekday' => ['nullable', 'integer', 'min:0', 'max:6'],
            'starts_at' => ['nullable', 'string', 'max:20'],
            'ends_at' => ['nullable', 'string', 'max:20'],
            'location' => ['nullable', 'string', 'max:160'],
        ]);

        $allowedClassIds = CoachClassScope::classIdsForRequest($request);
        if ($allowedClassIds !== null) {
            $classId = (string) ($data['academy_class_id'] ?? '');
            abort_unless($classId !== '' && CoachClassScope::allowsClass($allowedClassIds, $classId), 404);
        }

        $className = null;
        if (! empty($data['academy_class_id'])) {
            $className = AcademyClass::query()->withoutGlobalScopes()
                ->whereKey($data['academy_class_id'])
                ->value('name');
        }
        $facilityName = null;
        if (! empty($data['facility_id'])) {
            $facilityName = Facility::query()->withoutGlobalScopes()
                ->whereKey($data['facility_id'])
                ->value('name');
        }

        return [
            'title' => $data['title'] ?: ($className ?: ($data['location'] ?: 'Ώρα')),
            'academy_class_id' => $data['academy_class_id'] ?? null,
            'facility_id' => $data['facility_id'] ?? null,
            'weekday' => $data['weekday'] ?? 1,
            'starts_at' => $this->normalizeTime((string) ($data['starts_at'] ?? '')) ?: '18:00',
            'ends_at' => $this->normalizeTime((string) ($data['ends_at'] ?? '')) ?: '19:30',
            'meta' => [
                'location' => $facilityName ?: ($data['location'] ?? null),
            ],
        ];
    }

    private function normalizeTime(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        if (preg_match('/^\d{1,2}:\d{2}$/', $raw)) {
            [$h, $m] = array_map('intval', explode(':', $raw));

            return sprintf('%02d:%02d', $h, $m);
        }

        try {
            return Carbon::parse($raw)->format('H:i');
        } catch (\Throwable) {
            return null;
        }
    }
}
