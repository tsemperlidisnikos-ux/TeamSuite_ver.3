<?php

namespace App\Services\Seasons;

use App\Models\AcademyClass;
use App\Models\Athlete;
use App\Models\AthleteTransaction;
use App\Models\ClubSeason;
use App\Models\FeeChargeTemplate;
use App\Models\ScheduleSlot;
use App\Models\User;
use App\Services\Audit\ClubActivityLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SeasonRolloverService
{
    public function __construct(
        private readonly ClubActivityLogger $activity,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function preview(string $clubId, ?string $sourceSeasonId, bool $includeUnassigned): array
    {
        $classes = $this->sourceClasses($clubId, $sourceSeasonId, $includeUnassigned);
        $classIds = $classes->pluck('id');

        $athleteCount = $classIds->isEmpty()
            ? 0
            : (int) DB::table('academy_class_athlete')->whereIn('academy_class_id', $classIds)->distinct()->count('athlete_id');

        $slotCount = $classIds->isEmpty()
            ? 0
            : ScheduleSlot::query()->withoutGlobalScopes()
                ->where('club_id', $clubId)
                ->whereIn('academy_class_id', $classIds)
                ->count();

        $templateCount = FeeChargeTemplate::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->where('is_active', true)
            ->count();

        return [
            'class_count' => $classes->count(),
            'athlete_count' => $athleteCount,
            'schedule_count' => $slotCount,
            'template_count' => $templateCount,
            'classes' => $classes->map(fn (AcademyClass $class) => [
                'id' => $class->id,
                'name' => $class->name,
                'sport' => $class->sport,
                'athletes' => $class->athletes_count ?? $class->athletes()->count(),
            ])->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, int|string>
     */
    public function run(string $clubId, array $input, User $actor): array
    {
        $sourceSeasonId = filled($input['source_season_id'] ?? null) ? (string) $input['source_season_id'] : null;
        $includeUnassigned = filter_var($input['include_unassigned_classes'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $copyClasses = filter_var($input['copy_classes'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $copyRosters = filter_var($input['copy_rosters'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $copySchedule = filter_var($input['copy_schedule'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $moveAthletes = filter_var($input['move_athletes'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $generateFees = filter_var($input['generate_fees'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $activate = filter_var($input['activate_new_season'] ?? true, FILTER_VALIDATE_BOOLEAN);

        if ($sourceSeasonId) {
            $source = ClubSeason::query()->withoutGlobalScopes()
                ->where('club_id', $clubId)
                ->whereKey($sourceSeasonId)
                ->first();
            if (! $source) {
                throw ValidationException::withMessages([
                    'source_season_id' => 'Η σεζόν προέλευσης δεν βρέθηκε.',
                ]);
            }
        }

        $name = trim((string) ($input['name'] ?? ''));
        $exists = ClubSeason::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->where('name', $name)
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages([
                'name' => 'Υπάρχει ήδη σεζόν με αυτό το όνομα.',
            ]);
        }

        return DB::transaction(function () use (
            $clubId,
            $input,
            $actor,
            $sourceSeasonId,
            $includeUnassigned,
            $copyClasses,
            $copyRosters,
            $copySchedule,
            $moveAthletes,
            $generateFees,
            $activate,
            $name,
        ) {
            if ($activate) {
                ClubSeason::query()->withoutGlobalScopes()
                    ->where('club_id', $clubId)
                    ->update(['is_active' => false]);
            }

            $season = ClubSeason::query()->withoutGlobalScopes()->create([
                'id' => (string) Str::uuid(),
                'club_id' => $clubId,
                'name' => $name,
                'starts_on' => $input['starts_on'] ?? null,
                'ends_on' => $input['ends_on'] ?? null,
                'is_active' => $activate,
            ]);

            $classMap = [];
            $copiedClasses = 0;
            $copiedRosters = 0;
            $copiedSlots = 0;
            $movedAthletes = 0;
            $createdCharges = 0;

            $sourceClasses = $copyClasses
                ? $this->sourceClasses($clubId, $sourceSeasonId, $includeUnassigned)
                : collect();

            foreach ($sourceClasses as $sourceClass) {
                $copy = AcademyClass::query()->withoutGlobalScopes()->create([
                    'id' => (string) Str::uuid(),
                    'club_id' => $clubId,
                    'coach_id' => $sourceClass->coach_id,
                    'club_season_id' => $season->id,
                    'name' => $sourceClass->name,
                    'sport' => $sourceClass->sport,
                    'age_group' => $sourceClass->age_group,
                    'gender' => $sourceClass->gender,
                    'max_students' => $sourceClass->max_students,
                    'monthly_fee' => $sourceClass->monthly_fee,
                    'schedule_summary' => $sourceClass->schedule_summary,
                    'meta' => array_merge($sourceClass->meta ?? [], [
                        'rolled_from_class_id' => $sourceClass->id,
                    ]),
                ]);
                $classMap[$sourceClass->id] = $copy->id;
                $copiedClasses++;

                if ($copyRosters) {
                    $sourceClass->loadMissing('athletes');
                    foreach ($sourceClass->athletes as $athlete) {
                        $copy->athletes()->syncWithoutDetaching([
                            $athlete->id => ['is_primary' => (bool) $athlete->pivot->is_primary],
                        ]);
                        $copiedRosters++;
                    }
                }

                if ($copySchedule) {
                    $slots = ScheduleSlot::query()->withoutGlobalScopes()
                        ->where('club_id', $clubId)
                        ->where('academy_class_id', $sourceClass->id)
                        ->get();
                    foreach ($slots as $slot) {
                        ScheduleSlot::query()->withoutGlobalScopes()->create([
                            'id' => (string) Str::uuid(),
                            'club_id' => $clubId,
                            'academy_class_id' => $copy->id,
                            'facility_id' => $slot->facility_id,
                            'weekday' => $slot->weekday,
                            'starts_at' => $slot->starts_at,
                            'ends_at' => $slot->ends_at,
                            'title' => $slot->title,
                            'meta' => $slot->meta,
                        ]);
                        $copiedSlots++;
                    }
                }
            }

            if ($classMap !== []) {
                $this->remapFeeTemplates($clubId, $classMap);
                $this->remapAthleteClassMeta($clubId, $classMap);
            }

            if ($moveAthletes && $classMap !== []) {
                $movedAthletes = DB::table('academy_class_athlete')
                    ->whereIn('academy_class_id', array_keys($classMap))
                    ->delete();
            }

            if ($generateFees) {
                $year = filled($input['starts_on'] ?? null)
                    ? (int) substr((string) $input['starts_on'], 0, 4)
                    : (int) now()->year;
                $createdCharges = $this->generateFees($clubId, $year);
            }

            $this->activity->record(
                $clubId,
                'season.rollover',
                'Άνοιγμα νέας σεζόν',
                'Δημιουργήθηκε η σεζόν '.$season->name.' με '.$copiedClasses.' τμήματα.',
                ClubSeason::class,
                $season->id,
                [
                    'copied_classes' => $copiedClasses,
                    'copied_rosters' => $copiedRosters,
                    'copied_slots' => $copiedSlots,
                    'created_charges' => $createdCharges,
                ],
                $actor,
            );

            return [
                'season_id' => $season->id,
                'season_name' => $season->name,
                'copied_classes' => $copiedClasses,
                'copied_rosters' => $copiedRosters,
                'copied_slots' => $copiedSlots,
                'moved_athletes' => $movedAthletes,
                'created_charges' => $createdCharges,
            ];
        });
    }

    /**
     * @return Collection<int, AcademyClass>
     */
    private function sourceClasses(string $clubId, ?string $sourceSeasonId, bool $includeUnassigned)
    {
        return AcademyClass::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->withCount('athletes')
            ->where(function ($query) use ($sourceSeasonId, $includeUnassigned) {
                if ($sourceSeasonId) {
                    $query->where('club_season_id', $sourceSeasonId);
                    if ($includeUnassigned) {
                        $query->orWhereNull('club_season_id');
                    }
                } elseif ($includeUnassigned) {
                    $query->whereNull('club_season_id');
                } else {
                    $query->whereRaw('1 = 0');
                }
            })
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  array<string, string>  $classMap
     */
    private function remapFeeTemplates(string $clubId, array $classMap): void
    {
        $templates = FeeChargeTemplate::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->get();

        foreach ($templates as $template) {
            $meta = $template->meta ?? [];
            $classId = isset($meta['class_id']) ? (string) $meta['class_id'] : '';
            if ($classId !== '' && isset($classMap[$classId])) {
                $meta['class_id'] = $classMap[$classId];
                $template->meta = $meta;
                $template->save();
            }
        }
    }

    /**
     * @param  array<string, string>  $classMap
     */
    private function remapAthleteClassMeta(string $clubId, array $classMap): void
    {
        $athletes = Athlete::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->get(['id', 'meta']);

        foreach ($athletes as $athlete) {
            $meta = $athlete->meta ?? [];
            $changed = false;
            $primary = isset($meta['primary_class_id']) ? (string) $meta['primary_class_id'] : '';
            if ($primary !== '' && isset($classMap[$primary])) {
                $meta['primary_class_id'] = $classMap[$primary];
                $changed = true;
            }
            if (isset($meta['class_ids']) && is_array($meta['class_ids'])) {
                $meta['class_ids'] = array_values(array_map(
                    fn ($id) => $classMap[(string) $id] ?? $id,
                    $meta['class_ids'],
                ));
                $changed = true;
            }
            if ($changed) {
                $athlete->meta = $meta;
                $athlete->save();
            }
        }
    }

    private function generateFees(string $clubId, int $year): int
    {
        $created = 0;
        $templates = FeeChargeTemplate::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->where('is_active', true)
            ->get();

        foreach ($templates as $template) {
            $meta = $template->meta ?? [];
            $months = array_values(array_filter(
                array_map('intval', $meta['months'] ?? [(int) now()->month]),
                fn (int $month) => $month >= 1 && $month <= 12,
            ));
            if ($months === []) {
                $months = [(int) now()->month];
            }

            foreach ($this->athletesForTemplate($clubId, $template) as $athlete) {
                foreach ($months as $month) {
                    $exists = AthleteTransaction::query()->withoutGlobalScopes()
                        ->where('club_id', $clubId)
                        ->where('athlete_id', $athlete->id)
                        ->where('type', 'charge')
                        ->where('month', $month)
                        ->where('year', $year)
                        ->where('meta->template_id', $template->id)
                        ->exists();
                    if ($exists) {
                        continue;
                    }

                    $amount = (float) $template->amount;
                    $registration = (float) ($meta['registration_fee'] ?? 0);
                    $ticketAmount = (float) ($meta['season_ticket_amount'] ?? 0);
                    $ticketMonths = array_map('intval', $meta['season_ticket_months'] ?? []);
                    $isFirstMonth = $month === min($months);

                    if ($isFirstMonth && $registration > 0) {
                        $amount += $registration;
                    }
                    if ($ticketAmount > 0 && in_array($month, $ticketMonths, true) && count($ticketMonths) > 0) {
                        $amount += round($ticketAmount / count($ticketMonths), 2);
                    }
                    if ($amount <= 0) {
                        continue;
                    }

                    AthleteTransaction::query()->withoutGlobalScopes()->create([
                        'id' => (string) Str::uuid(),
                        'club_id' => $clubId,
                        'athlete_id' => $athlete->id,
                        'type' => 'charge',
                        'amount' => $amount,
                        'month' => $month,
                        'year' => $year,
                        'comments' => $template->name,
                        'meta' => [
                            'template_id' => $template->id,
                            'generated' => true,
                            'season_rollover' => true,
                        ],
                    ]);
                    $created++;
                }
            }
        }

        return $created;
    }

    /**
     * @return Collection<int, Athlete>
     */
    private function athletesForTemplate(string $clubId, FeeChargeTemplate $template)
    {
        $meta = $template->meta ?? [];
        $appliesTo = $template->applies_to ?: 'all';
        $sport = trim((string) ($meta['sport'] ?? ''));
        $classId = $meta['class_id'] ?? null;
        $athleteId = $meta['athlete_id'] ?? null;

        $query = Athlete::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->where('status', 'active');

        if ($appliesTo === 'athlete' && $athleteId) {
            $query->where('id', $athleteId);
        } elseif ($appliesTo === 'class' && $classId) {
            $query->whereHas('classes', fn ($classes) => $classes->where('academy_classes.id', $classId));
        }

        if ($sport !== '') {
            $query->where(function ($inner) use ($sport) {
                $inner->where('sport', $sport)
                    ->orWhere('meta->sports', 'like', '%'.$sport.'%')
                    ->orWhereHas('classes', fn ($classes) => $classes->where('sport', $sport));
            });
        }

        return $query->get(['id']);
    }
}
