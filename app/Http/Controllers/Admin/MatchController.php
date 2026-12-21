<?php

namespace App\Http\Controllers\Admin;

use App\Models\AcademyClass;
use App\Models\Facility;
use App\Models\Sport;
use App\Models\SportMatch;
use App\Support\AthleteSelfScope;
use App\Support\CoachClassScope;
use App\Support\FamilyRoleAccess;
use App\Support\ParentChildScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

class MatchController extends ClubResourceController
{
    protected function resourceKey(): string
    {
        return 'matches';
    }

    protected function clubQuery(string $modelClass, Request $request): Builder
    {
        $builder = parent::clubQuery($modelClass, $request);

        if ($modelClass !== SportMatch::class) {
            return $builder;
        }

        $allowedClassIds = CoachClassScope::classIdsForRequest($request);
        if ($allowedClassIds !== null) {
            $sport = CoachClassScope::sportForRequest($request);

            return $builder->where(function (Builder $query) use ($allowedClassIds, $sport) {
                $query->whereIn('academy_class_id', $allowedClassIds === [] ? ['00000000-0000-0000-0000-000000000000'] : $allowedClassIds);
                if ($sport) {
                    $query->orWhere(function (Builder $inner) use ($sport) {
                        $inner->whereNull('academy_class_id')
                            ->where('meta->sport', $sport);
                    });
                }
            });
        }

        $familyClassIds = ParentChildScope::classIdsForRequest($request)
            ?? AthleteSelfScope::classIdsForRequest($request);
        if ($familyClassIds === null) {
            return $builder;
        }

        return $builder->whereIn('academy_class_id', ParentChildScope::queryIds($familyClassIds));
    }

    public function index(Request $request): Response
    {
        $this->repairLegacyMatches($request);

        $clubId = $this->clubId($request);
        $allowedClassIds = FamilyRoleAccess::scopedClassIds($request);
        $coachSport = CoachClassScope::sportForRequest($request);
        $canManage = ! FamilyRoleAccess::isFamily($request);
        $classes = AcademyClass::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->when($allowedClassIds !== null, function ($query) use ($allowedClassIds) {
                $query->whereIn('id', ParentChildScope::queryIds($allowedClassIds));
            })
            ->orderBy('name')
            ->get(['id', 'name', 'sport']);
        $facilities = Facility::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->orderBy('name')
            ->get(['id', 'name']);
        $sports = Sport::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->orderBy('name')
            ->pluck('name')
            ->when($coachSport, fn ($names) => $names->filter(fn ($name) => CoachClassScope::sportsMatch((string) $name, $coachSport)))
            ->values()
            ->all();

        $fields = array_map(function (array $field) use ($classes, $facilities, $sports) {
            if ($field['name'] === 'academy_class_id') {
                $field['options'] = $classes->map(fn (AcademyClass $c) => [
                    'value' => (string) $c->id,
                    'label' => $c->name,
                ])->values()->all();
            }
            if ($field['name'] === 'venue') {
                $field['type'] = 'select';
                $field['options'] = $facilities->map(fn (Facility $f) => [
                    'value' => $f->name,
                    'label' => $f->name,
                ])->values()->all();
            }
            if ($field['name'] === 'sport') {
                $field['options'] = collect($sports)->map(fn (string $name) => [
                    'value' => $name,
                    'label' => $name,
                ])->values()->all();
            }

            return $field;
        }, $this->config()['fields']);

        return parent::index($request)->with([
            'fields' => $fields,
            'sports' => $sports,
            'classes' => $classes,
            'facilities' => $facilities,
            'canManage' => $canManage,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        ParentChildScope::denyWrites($request);
        FamilyRoleAccess::denyWrites($request);

        $payload = $this->validatedMatch($request);
        $this->assertCoachMatch($request, $payload);
        $this->clubResourceStore($request, SportMatch::class, $payload);

        return $this->redirectToIndex('admin.matches', 'Ο αγώνας καταχωρήθηκε.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        ParentChildScope::denyWrites($request);
        FamilyRoleAccess::denyWrites($request);

        $record = $this->clubQuery(SportMatch::class, $request)->findOrFail($id);
        $payload = $this->validatedMatch($request, is_array($record->meta) ? $record->meta : []);
        $this->assertCoachMatch($request, $payload);
        $this->clubResourceUpdate($request, SportMatch::class, $id, $payload);

        return $this->redirectToIndex('admin.matches', 'Ο αγώνας ενημερώθηκε.');
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        ParentChildScope::denyWrites($request);
        FamilyRoleAccess::denyWrites($request);

        return parent::destroy($request, $id);
    }

    /**
     * @param  array<string, mixed>  $existingMeta
     * @return array<string, mixed>
     */
    private function validatedMatch(Request $request, array $existingMeta = []): array
    {
        $data = $request->validate([
            'opponent' => ['required', 'string', 'max:160'],
            'starts_at' => ['required_without:date', 'nullable', 'date'],
            'date' => ['required_without:starts_at', 'nullable', 'date'],
            'time' => ['nullable', 'date_format:H:i'],
            'sport' => ['nullable', 'string', 'max:120'],
            'academy_class_id' => ['nullable', 'uuid'],
            'venue' => ['nullable', 'string', 'max:160'],
            'location' => ['nullable', 'string', 'max:160'],
            'home_away' => ['nullable', 'in:home,away,neutral'],
            'status' => ['nullable', 'in:scheduled,played,cancelled,postponed'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'score_for' => ['nullable', 'integer', 'min:0'],
            'score_against' => ['nullable', 'integer', 'min:0'],
        ]);

        $coachSport = CoachClassScope::sportForRequest($request);
        if ($coachSport) {
            $data['sport'] = $coachSport;
        }

        $startsAt = $data['starts_at'] ?? null;
        if (! empty($data['date'])) {
            $time = $data['time'] ?? '18:00';
            $startsAt = Carbon::parse($data['date'].' '.$time)->toDateTimeString();
        }

        $venue = $data['venue'] ?? $data['location'] ?? null;
        $meta = $existingMeta;
        if (! empty($data['sport'])) {
            $meta['sport'] = $data['sport'];
        } elseif (array_key_exists('sport', $data)) {
            unset($meta['sport']);
        }
        if (array_key_exists('notes', $data)) {
            if ($data['notes'] === null || $data['notes'] === '') {
                unset($meta['notes']);
            } else {
                $meta['notes'] = $data['notes'];
            }
        }
        if (! empty($data['academy_class_id'])) {
            $className = AcademyClass::query()->withoutGlobalScopes()
                ->whereKey($data['academy_class_id'])
                ->value('name');
            if (is_string($className) && $className !== '') {
                $meta['class_name'] = $className;
            }
        }
        if (is_string($venue) && $venue !== '') {
            $meta['location'] = $venue;
        }

        $payload = [
            'opponent' => $data['opponent'],
            'starts_at' => $startsAt,
            'academy_class_id' => $data['academy_class_id'] ?? null,
            'venue' => $venue,
            'home_away' => $data['home_away'] ?? 'home',
            'status' => $data['status'] ?? 'scheduled',
            'meta' => $meta,
        ];

        if (($payload['status'] ?? '') === 'played') {
            $payload['score_for'] = $data['score_for'] ?? null;
            $payload['score_against'] = $data['score_against'] ?? null;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assertCoachMatch(Request $request, array $payload): void
    {
        $allowedClassIds = CoachClassScope::classIdsForRequest($request);
        if ($allowedClassIds === null) {
            return;
        }

        $classId = (string) ($payload['academy_class_id'] ?? '');
        if ($classId !== '') {
            abort_unless(CoachClassScope::allowsClass($allowedClassIds, $classId), 404);
        }
    }

    private function repairLegacyMatches(Request $request): void
    {
        $this->clubQuery(SportMatch::class, $request)
            ->orderBy('id')
            ->each(function (SportMatch $match) {
                $match->normalizeLegacyImport();
            });
    }
}
