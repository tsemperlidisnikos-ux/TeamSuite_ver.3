<?php

namespace App\Http\Controllers\Admin;

use App\Models\AcademyClass;
use App\Models\Facility;
use App\Models\Sport;
use App\Models\Training;
use App\Services\Facilities\CourtConflictService;
use App\Services\Trainings\MissingAttendanceTrainings;
use App\Support\CoachClassScope;
use App\Support\FamilyRoleAccess;
use App\Support\ParentChildScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Response;

class TrainingController extends ClubResourceController
{
    /** @var array<string, AcademyClass|null> */
    private array $classLookup = [];

    /** @var array<string, string> */
    private array $facilityLookup = [];

    public function __construct(
        private readonly MissingAttendanceTrainings $missingAttendance,
        private readonly CourtConflictService $courtConflicts,
    ) {}

    protected function resourceKey(): string
    {
        return 'trainings';
    }

    protected function clubQuery(string $modelClass, Request $request): Builder
    {
        $builder = parent::clubQuery($modelClass, $request);

        if ($modelClass !== Training::class) {
            return $builder;
        }

        $allowedClassIds = $this->scopedClassIds($request);
        if ($allowedClassIds === null) {
            return $builder;
        }

        if ($allowedClassIds === []) {
            return $builder->whereRaw('1 = 0');
        }

        return $builder->whereIn('academy_class_id', $allowedClassIds);
    }

    /**
     * Coach, parent, or athlete class scope. Null means the whole club.
     *
     * @return list<string>|null
     */
    private function scopedClassIds(Request $request): ?array
    {
        return FamilyRoleAccess::scopedClassIds($request);
    }

    public function index(Request $request): Response
    {
        $this->classLookup = [];
        $this->facilityLookup = Facility::query()->withoutGlobalScopes()
            ->where('club_id', $this->clubId($request))
            ->pluck('name', 'id')
            ->all();
        $this->repairLegacyTrainings($request);
        $response = parent::index($request);

        $clubId = $this->clubId($request);
        $allowedClassIds = $this->scopedClassIds($request);
        $canManage = ! FamilyRoleAccess::isFamily($request);
        $missing = $canManage ? $this->missingAttendance->forClub($clubId, $allowedClassIds) : [];

        $classesQuery = AcademyClass::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->orderBy('name');
        if (is_array($allowedClassIds)) {
            $classesQuery->whereIn('id', $allowedClassIds === [] ? ['00000000-0000-0000-0000-000000000000'] : $allowedClassIds);
        }

        return $response->with([
            'missingAttendance' => array_slice($missing, 0, 50),
            'missingAttendanceCount' => count($missing),
            'classes' => $classesQuery->get(['id', 'name', 'sport', 'meta'])->map(function (AcademyClass $class) {
                $meta = is_array($class->meta) ? $class->meta : [];

                return [
                    'id' => $class->id,
                    'name' => $class->name,
                    'sport' => $class->sport,
                    'attendance_required' => ($meta['attendance_required'] ?? true) !== false,
                ];
            })->values(),
            'sports' => Sport::query()->withoutGlobalScopes()
                ->where('club_id', $clubId)
                ->orderBy('name')
                ->pluck('name')
                ->values(),
            'facilities' => Facility::query()->withoutGlobalScopes()
                ->where('club_id', $clubId)
                ->orderBy('name')
                ->get(['id', 'name']),
            'canManage' => $canManage,
            'courtConflicts' => $canManage
                ? $this->courtConflicts->upcoming($clubId, now()->startOfDay(), now()->addDays(60)->endOfDay())
                : [],
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  class-string  $modelClass
     * @return array<string, mixed>
     */
    protected function enrichIndexRow(array $row, string $modelClass): array
    {
        $row = parent::enrichIndexRow($row, $modelClass);

        $classId = $row['academy_class_id'] ?? null;
        if (is_string($classId) && $classId !== '') {
            if (! array_key_exists($classId, $this->classLookup)) {
                $this->classLookup[$classId] = AcademyClass::query()->withoutGlobalScopes()
                    ->whereKey($classId)
                    ->first(['id', 'name', 'sport']);
            }
            $class = $this->classLookup[$classId];
            if ($class) {
                $row['class_name'] = $class->name;
                $row['sport'] = $class->sport ?: ($row['sport'] ?? '—');
            }
        }

        $starts = $row['starts_at'] ?? null;
        $ends = $row['ends_at'] ?? null;
        $startsDt = is_string($starts) ? Carbon::parse($starts) : null;
        $endsDt = is_string($ends) ? Carbon::parse($ends) : null;
        $row['date'] = $startsDt?->toDateString();
        $row['start_time'] = $startsDt?->format('H:i') ?? '—';
        $row['end_time'] = $endsDt?->format('H:i') ?? '—';
        $meta = is_array($row['meta'] ?? null) ? $row['meta'] : [];
        $row['attendance_required'] = ($meta['attendance_required'] ?? true) !== false;
        $row['facility_id'] = $row['facility_id'] ?? null;
        $facilityId = is_string($row['facility_id']) ? $row['facility_id'] : null;
        $row['location'] = Training::locationLabel(
            is_string($row['title'] ?? null) ? $row['title'] : null,
            $meta,
            $facilityId ? ($this->facilityLookup[$facilityId] ?? null) : null,
        );

        return $row;
    }

    private function repairLegacyTrainings(Request $request): void
    {
        $this->clubQuery(Training::class, $request)
            ->where('title', 'like', 'Legacy%')
            ->orderBy('id')
            ->each(function (Training $training) {
                $training->normalizeLegacyImport();
            });
    }

    public function store(Request $request): RedirectResponse
    {
        ParentChildScope::denyWrites($request);
        FamilyRoleAccess::denyWrites($request);

        $payload = $this->validatedTraining($request);
        $this->assertTrainingPayloadAvailable($request, $payload);
        $this->clubResourceStore($request, Training::class, $payload);
        $this->syncClassAttendance($request, $payload);

        return $this->redirectToIndex('admin.trainings', 'Η προπόνηση δημιουργήθηκε.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        ParentChildScope::denyWrites($request);
        FamilyRoleAccess::denyWrites($request);

        $payload = $this->validatedTraining($request, false);
        $record = $this->clubQuery(Training::class, $request)->findOrFail($id);
        if (isset($payload['meta'])) {
            $existing = is_array($record->meta) ? $record->meta : [];
            $payload['meta'] = array_merge($existing, $payload['meta']);
        }
        $this->assertTrainingPayloadAvailable($request, $payload, $record);
        $this->clubResourceUpdate($request, Training::class, $id, $payload);
        $this->syncClassAttendance($request, $payload);

        return $this->redirectToIndex('admin.trainings', 'Η προπόνηση ενημερώθηκε.');
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        ParentChildScope::denyWrites($request);
        FamilyRoleAccess::denyWrites($request);

        return parent::destroy($request, $id);
    }

    public function remindTomorrow(Request $request): RedirectResponse
    {
        ParentChildScope::denyWrites($request);
        FamilyRoleAccess::denyWrites($request);

        $start = now()->addDay()->startOfDay();
        $end = $start->copy()->endOfDay();

        $count = $this->clubQuery(Training::class, $request)
            ->whereBetween('starts_at', [$start, $end])
            ->where('status', '!=', 'cancelled')
            ->count();

        return back()->with(
            'success',
            $count > 0
                ? "Προετοιμάστηκε υπενθύμιση για {$count} προπονήσεις αύριο."
                : 'Δεν υπάρχουν προπονήσεις αύριο για υπενθύμιση.',
        );
    }

    public function bulkUpdate(Request $request): RedirectResponse
    {
        ParentChildScope::denyWrites($request);
        FamilyRoleAccess::denyWrites($request);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['uuid'],
            'status' => ['nullable', 'in:scheduled,done,cancelled'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'location' => ['nullable', 'string', 'max:160'],
            'facility_id' => ['nullable', 'uuid'],
        ]);

        $trainings = $this->clubQuery(Training::class, $request)
            ->whereIn('id', $data['ids'])
            ->get();

        foreach ($trainings as $training) {
            $preview = $training->replicate();
            $preview->id = $training->id;
            if (! empty($data['status'])) {
                $preview->status = $data['status'];
            }
            if (! empty($data['start_time']) && $preview->starts_at) {
                $preview->starts_at = Carbon::parse($preview->starts_at->toDateString().' '.$data['start_time']);
            }
            if (! empty($data['end_time']) && $preview->starts_at) {
                $preview->ends_at = Carbon::parse($preview->starts_at->toDateString().' '.$data['end_time']);
            }
            if (array_key_exists('location', $data) && $data['location'] !== null && $data['location'] !== '') {
                $preview->title = $data['location'];
            }
            if (! empty($data['facility_id'])) {
                $preview->facility_id = $data['facility_id'];
            }
            $this->assertTrainingModelAvailable($request, $preview, $training->id);
        }

        $updated = 0;
        foreach ($trainings as $training) {
            if (! empty($data['status'])) {
                $training->status = $data['status'];
            }
            if (! empty($data['start_time']) && $training->starts_at) {
                $training->starts_at = Carbon::parse($training->starts_at->toDateString().' '.$data['start_time']);
            }
            if (! empty($data['end_time']) && $training->starts_at) {
                $training->ends_at = Carbon::parse($training->starts_at->toDateString().' '.$data['end_time']);
            }
            if (array_key_exists('location', $data) && $data['location'] !== null && $data['location'] !== '') {
                $training->title = $data['location'];
            }
            if (! empty($data['facility_id'])) {
                $training->facility_id = $data['facility_id'];
            }
            $training->save();
            $updated++;
        }

        return back()->with('success', "Ενημερώθηκαν {$updated} προπονήσεις.");
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        ParentChildScope::denyWrites($request);
        FamilyRoleAccess::denyWrites($request);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['uuid'],
        ]);

        $deleted = $this->clubQuery(Training::class, $request)
            ->whereIn('id', $data['ids'])
            ->delete();

        return back()->with('success', "Διαγράφηκαν {$deleted} προπονήσεις.");
    }

    public function createRecurring(Request $request): RedirectResponse
    {
        ParentChildScope::denyWrites($request);
        FamilyRoleAccess::denyWrites($request);

        $data = $request->validate([
            'weekdays' => ['required', 'array', 'min:1'],
            'weekdays.*' => ['integer', 'min:0', 'max:6'],
            'starts_time' => ['nullable', 'date_format:H:i'],
            'ends_time' => ['nullable', 'date_format:H:i'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'title' => ['nullable', 'string', 'max:160'],
            'weeks' => ['nullable', 'integer', 'min:1', 'max:12'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'academy_class_id' => ['nullable', 'uuid'],
            'sport' => ['nullable', 'string', 'max:120'],
            'attendance_required' => ['nullable', 'boolean'],
            'facility_id' => ['nullable', 'uuid'],
            'weekday_times' => ['nullable', 'array'],
        ]);

        $allowedClassIds = CoachClassScope::classIdsForRequest($request);
        if ($allowedClassIds !== null) {
            $classId = (string) ($data['academy_class_id'] ?? '');
            abort_unless($classId !== '' && CoachClassScope::allowsClass($allowedClassIds, $classId), 404);
        }

        $startDate = ! empty($data['start_date']) ? Carbon::parse($data['start_date'])->startOfDay() : now()->startOfDay();
        $endDate = ! empty($data['end_date'])
            ? Carbon::parse($data['end_date'])->endOfDay()
            : $startDate->copy()->addWeeks((int) ($data['weeks'] ?? 4));
        $title = $data['title'] ?: 'Προπόνηση';
        $clubId = $this->clubId($request);
        $created = 0;
        $weekdays = array_map('intval', $data['weekdays']);
        $defaultStart = $data['starts_time'] ?? '18:00';
        $defaultEnd = $data['ends_time'] ?? null;
        $weekdayTimes = is_array($data['weekday_times'] ?? null) ? $data['weekday_times'] : [];

        $planned = [];
        $cursor = $startDate->copy();
        while ($cursor->lte($endDate)) {
            if (in_array($cursor->dayOfWeek, $weekdays, true)) {
                $dayTimes = is_array($weekdayTimes[$cursor->dayOfWeek] ?? null)
                    ? $weekdayTimes[$cursor->dayOfWeek]
                    : [];
                $startTime = $dayTimes['start_time'] ?? $defaultStart;
                $endTime = $dayTimes['end_time'] ?? $defaultEnd;
                $location = $dayTimes['location'] ?? $title;
                $startsAt = Carbon::parse($cursor->toDateString().' '.$startTime);
                $endsAt = $endTime
                    ? Carbon::parse($cursor->toDateString().' '.$endTime)
                    : $startsAt->copy()->addHour()->addMinutes(30);

                $exists = $this->clubQuery(Training::class, $request)
                    ->where('starts_at', $startsAt)
                    ->when(
                        ! empty($data['academy_class_id']),
                        fn ($q) => $q->where('academy_class_id', $data['academy_class_id']),
                    )
                    ->exists();

                if (! $exists) {
                    $this->courtConflicts->assertTrainingAvailable(
                        $clubId,
                        $data['facility_id'] ?? null,
                        $location ?: $title,
                        $startsAt,
                        $endsAt,
                    );
                    $planned[] = [$location, $startsAt, $endsAt];
                }
            }
            $cursor->addDay();
        }

        foreach ($planned as [$location, $startsAt, $endsAt]) {
            Training::query()->withoutGlobalScopes()->create([
                'id' => (string) Str::uuid(),
                'club_id' => $clubId,
                'academy_class_id' => $data['academy_class_id'] ?? null,
                'facility_id' => $data['facility_id'] ?? null,
                'title' => $location ?: 'Προπόνηση',
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'notes' => $data['notes'] ?? null,
                'status' => 'scheduled',
                'meta' => [
                    'sport' => $data['sport'] ?? null,
                    'attendance_required' => array_key_exists('attendance_required', $data)
                        ? (bool) $data['attendance_required']
                        : true,
                ],
            ]);
            $created++;
        }

        return back()->with('success', "Δημιουργήθηκαν {$created} επαναλαμβανόμενες προπονήσεις.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedTraining(Request $request, bool $creating = true): array
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:160'],
            'starts_at' => [$creating ? 'required_without:date' : 'nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'date' => [$creating ? 'required_without:starts_at' : 'nullable', 'date'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', 'in:scheduled,done,cancelled'],
            'academy_class_id' => ['nullable', 'uuid'],
            'facility_id' => ['nullable', 'uuid'],
            'sport' => ['nullable', 'string', 'max:120'],
            'attendance_required' => ['nullable', 'boolean'],
            'location' => ['nullable', 'string', 'max:160'],
        ]);

        $allowedClassIds = CoachClassScope::classIdsForRequest($request);
        if ($allowedClassIds !== null) {
            $classId = (string) ($data['academy_class_id'] ?? '');
            if ($classId !== '' || $creating) {
                abort_unless($classId !== '' && CoachClassScope::allowsClass($allowedClassIds, $classId), 404);
            }
            $coachSport = CoachClassScope::sportForRequest($request);
            if ($coachSport) {
                $data['sport'] = $coachSport;
            }
        }

        $startsAt = $data['starts_at'] ?? null;
        if (! empty($data['date'])) {
            $time = $data['start_time'] ?? '18:00';
            $startsAt = Carbon::parse($data['date'].' '.$time)->toDateTimeString();
        }
        $endsAt = $data['ends_at'] ?? null;
        if (! empty($data['date']) && ! empty($data['end_time'])) {
            $endsAt = Carbon::parse($data['date'].' '.$data['end_time'])->toDateTimeString();
        }

        $location = $data['location'] ?? $data['title'] ?? null;
        $meta = [];
        if (! empty($data['sport'])) {
            $meta['sport'] = $data['sport'];
        }
        if (array_key_exists('attendance_required', $data)) {
            $meta['attendance_required'] = filter_var($data['attendance_required'], FILTER_VALIDATE_BOOLEAN);
        }

        $payload = [
            'title' => $location ?: 'Προπόνηση',
            'notes' => $data['notes'] ?? null,
            'status' => $data['status'] ?? 'scheduled',
            'academy_class_id' => $data['academy_class_id'] ?? null,
            'facility_id' => $data['facility_id'] ?? null,
        ];
        if ($startsAt) {
            $payload['starts_at'] = $startsAt;
        }
        if ($endsAt) {
            $payload['ends_at'] = $endsAt;
        }
        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assertTrainingPayloadAvailable(Request $request, array $payload, ?Training $existing = null): void
    {
        $startsAt = $payload['starts_at'] ?? $existing?->starts_at;
        if ($startsAt === null) {
            return;
        }

        $training = $existing?->replicate() ?? new Training;
        if ($existing) {
            $training->id = $existing->id;
        }
        $training->fill($payload);
        if (! isset($payload['starts_at']) && $existing?->starts_at) {
            $training->starts_at = $existing->starts_at;
        }
        if (! array_key_exists('ends_at', $payload) && $existing?->ends_at) {
            $training->ends_at = $existing->ends_at;
        }
        if (! array_key_exists('facility_id', $payload) && $existing) {
            $training->facility_id = $existing->facility_id;
        }
        if (! array_key_exists('title', $payload) && $existing) {
            $training->title = $existing->title;
        }
        if (! array_key_exists('meta', $payload) && $existing) {
            $training->meta = $existing->meta;
        }
        if (! array_key_exists('status', $payload) && $existing) {
            $training->status = $existing->status;
        }
        if (! array_key_exists('notes', $payload) && $existing) {
            $training->notes = $existing->notes;
        }

        $this->assertTrainingModelAvailable($request, $training, $existing?->id);
    }

    private function assertTrainingModelAvailable(Request $request, Training $training, ?string $ignoreTrainingId = null): void
    {
        if (! $training->starts_at) {
            return;
        }

        $meta = is_array($training->meta) ? $training->meta : [];
        $facilityName = null;
        if (is_string($training->facility_id) && $training->facility_id !== '') {
            $facilityName = Facility::query()->withoutGlobalScopes()
                ->where('club_id', $this->clubId($request))
                ->whereKey($training->facility_id)
                ->value('name');
        }
        $location = Training::locationLabel($training->title, $meta, is_string($facilityName) ? $facilityName : null);
        if ($location === '—') {
            $location = trim((string) $training->notes) ?: null;
        }

        $this->courtConflicts->assertTrainingAvailable(
            $this->clubId($request),
            $training->facility_id,
            $location === '—' ? null : $location,
            Carbon::parse($training->starts_at),
            $training->ends_at ? Carbon::parse($training->ends_at) : null,
            $ignoreTrainingId,
            (string) ($training->status ?: 'scheduled'),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function syncClassAttendance(Request $request, array $payload): void
    {
        if (empty($payload['academy_class_id']) || ! array_key_exists('meta', $payload)) {
            return;
        }
        $meta = is_array($payload['meta']) ? $payload['meta'] : [];
        if (! array_key_exists('attendance_required', $meta)) {
            return;
        }

        $class = AcademyClass::query()->withoutGlobalScopes()
            ->where('club_id', $this->clubId($request))
            ->whereKey($payload['academy_class_id'])
            ->first();
        if (! $class) {
            return;
        }
        $classMeta = is_array($class->meta) ? $class->meta : [];
        $classMeta['attendance_required'] = (bool) $meta['attendance_required'];
        $class->meta = $classMeta;
        $class->save();
    }
}
