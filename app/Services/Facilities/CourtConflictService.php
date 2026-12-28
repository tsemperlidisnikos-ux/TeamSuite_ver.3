<?php

namespace App\Services\Facilities;

use App\Models\Facility;
use App\Models\RentalBooking;
use App\Models\ScheduleSlot;
use App\Models\SportMatch;
use App\Models\Training;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class CourtConflictService
{
    /**
     * @return list<array{
     *     date: string,
     *     start_time: string,
     *     end_time: string,
     *     facility_id: string|null,
     *     facility_name: string,
     *     training_label: string,
     *     training_start: string,
     *     training_end: string,
     *     rental_id: string,
     *     rental_label: string,
     *     suggestions: list<string>
     * }>
     */
    public function upcoming(
        string $clubId,
        Carbon $from,
        Carbon $to,
        bool $includeCustomerNames = true,
    ): array {
        $snapshot = $this->snapshot($clubId, $from, $to);
        $conflicts = [];

        foreach ($snapshot['rentals'] as $rental) {
            $facilityId = $this->rentalFacilityId($rental, $snapshot['facilities']);
            if ($facilityId === null) {
                continue;
            }

            [$rentalStart, $rentalEnd] = $this->rentalWindow($rental);
            $facilityName = $snapshot['facilityNames'][$facilityId] ?? 'Γήπεδο';
            $matchedTraining = false;

            foreach ($snapshot['trainings'] as $training) {
                if ($this->trainingFacilityId($training, $snapshot['facilities']) !== $facilityId) {
                    continue;
                }

                [$trainingStart, $trainingEnd] = $this->trainingWindow($training);
                if (! $this->overlaps($rentalStart, $rentalEnd, $trainingStart, $trainingEnd)) {
                    continue;
                }

                $matchedTraining = true;
                $conflicts[] = $this->conflictRow(
                    $snapshot,
                    $facilityId,
                    $facilityName,
                    $rental,
                    $rentalStart,
                    $rentalEnd,
                    $this->trainingLabel($training),
                    $trainingStart,
                    $trainingEnd,
                    $includeCustomerNames,
                );
            }

            if ($matchedTraining) {
                continue;
            }

            foreach ($snapshot['slots'] as $slot) {
                if ($this->slotFacilityId($slot, $snapshot['facilities']) !== $facilityId) {
                    continue;
                }
                if ((int) $slot->weekday !== (int) $rentalStart->dayOfWeek) {
                    continue;
                }

                [$slotStart, $slotEnd] = $this->slotWindow($slot, $rentalStart->toDateString());
                if (! $this->overlaps($rentalStart, $rentalEnd, $slotStart, $slotEnd)) {
                    continue;
                }

                $conflicts[] = $this->conflictRow(
                    $snapshot,
                    $facilityId,
                    $facilityName,
                    $rental,
                    $rentalStart,
                    $rentalEnd,
                    'Προπόνηση τμήματος',
                    $slotStart,
                    $slotEnd,
                    $includeCustomerNames,
                );
            }
        }

        usort($conflicts, function (array $left, array $right): int {
            return [$left['date'], $left['start_time'], $left['facility_name']]
                <=> [$right['date'], $right['start_time'], $right['facility_name']];
        });

        return $conflicts;
    }

    public function assertRentalAvailable(
        string $clubId,
        ?string $facilityId,
        Carbon $startsAt,
        Carbon $endsAt,
        ?string $ignoreRentalId = null,
        bool $public = false,
    ): void {
        if ($facilityId === null || $facilityId === '') {
            return;
        }

        $endsAt = $this->normalizedEnd($startsAt, $endsAt);
        $snapshot = $this->snapshot($clubId, $startsAt->copy()->startOfDay(), $endsAt->copy()->endOfDay(), $ignoreRentalId);
        $facility = $snapshot['facilities']->firstWhere('id', $facilityId);
        if (! $facility instanceof Facility) {
            return;
        }

        $blocker = $this->trainingBlocker($snapshot, $facilityId, $startsAt, $endsAt)
            ?? $this->slotBlocker($snapshot, $facilityId, $startsAt, $endsAt);

        if ($blocker === null) {
            return;
        }

        if ($public) {
            throw ValidationException::withMessages([
                'facility_id' => 'Η ώρα δεν είναι διαθέσιμη για αυτό το γήπεδο.',
            ]);
        }

        $suggestions = $this->suggestions($snapshot, $facilityId, $startsAt, $endsAt);
        $message = sprintf(
            'Σύγκρουση γηπέδου: το %s είναι κατειλημμένο από %s %s–%s.',
            $facility->name,
            $blocker['label'],
            $blocker['start']->format('H:i'),
            $blocker['end']->format('H:i'),
        );

        throw ValidationException::withMessages([
            'facility_id' => $this->withSuggestions($message, $suggestions),
        ]);
    }

    public function assertTrainingAvailable(
        string $clubId,
        ?string $facilityId,
        ?string $location,
        Carbon $startsAt,
        ?Carbon $endsAt,
        ?string $ignoreTrainingId = null,
        string $status = 'scheduled',
    ): void {
        if ($status === 'cancelled') {
            return;
        }

        $endsAt = $this->normalizedEnd($startsAt, $endsAt ?? $startsAt->copy()->addHour());
        $snapshot = $this->snapshot(
            $clubId,
            $startsAt->copy()->startOfDay(),
            $endsAt->copy()->endOfDay(),
            null,
            $ignoreTrainingId,
        );

        $resolvedFacilityId = $this->resolveFacilityId($facilityId, $location, $snapshot['facilities']);
        if ($resolvedFacilityId === null) {
            return;
        }

        $facilityName = $snapshot['facilityNames'][$resolvedFacilityId] ?? 'Γήπεδο';
        $rental = $this->rentalBlocker($snapshot, $resolvedFacilityId, $startsAt, $endsAt);
        if ($rental === null) {
            return;
        }

        $suggestions = $this->suggestions($snapshot, $resolvedFacilityId, $startsAt, $endsAt);
        $message = sprintf(
            'Σύγκρουση γηπέδου: το %s έχει ενοικίαση %s–%s.',
            $facilityName,
            $rental['start']->format('H:i'),
            $rental['end']->format('H:i'),
        );

        throw ValidationException::withMessages([
            'facility_id' => $this->withSuggestions($message, $suggestions),
        ]);
    }

    public function trainingWouldConflict(
        string $clubId,
        ?string $facilityId,
        ?string $location,
        Carbon $startsAt,
        ?Carbon $endsAt,
    ): bool {
        try {
            $this->assertTrainingAvailable($clubId, $facilityId, $location, $startsAt, $endsAt);
        } catch (ValidationException) {
            return true;
        }

        return false;
    }

    public function assertScheduleSlotAvailable(
        string $clubId,
        ?string $facilityId,
        ?string $location,
        int $weekday,
        string $startTime,
        string $endTime,
        ?string $ignoreSlotId = null,
    ): void {
        $from = now()->startOfDay();
        $to = now()->addDays(60)->endOfDay();
        $snapshot = $this->snapshot($clubId, $from, $to, null, null, $ignoreSlotId);
        $resolvedFacilityId = $this->resolveFacilityId($facilityId, $location, $snapshot['facilities']);
        if ($resolvedFacilityId === null) {
            return;
        }

        $cursor = $from->copy();
        while ($cursor->lte($to)) {
            if ((int) $cursor->dayOfWeek === $weekday) {
                [$slotStart, $slotEnd] = $this->clockWindow($cursor->toDateString(), $startTime, $endTime);
                $rental = $this->rentalBlocker($snapshot, $resolvedFacilityId, $slotStart, $slotEnd);
                if ($rental !== null) {
                    $facilityName = $snapshot['facilityNames'][$resolvedFacilityId] ?? 'Γήπεδο';
                    $suggestions = $this->suggestions($snapshot, $resolvedFacilityId, $slotStart, $slotEnd);
                    $message = sprintf(
                        'Σύγκρουση γηπέδου: το %s έχει ενοικίαση στις %s %s–%s.',
                        $facilityName,
                        $slotStart->format('d/m/Y'),
                        $rental['start']->format('H:i'),
                        $rental['end']->format('H:i'),
                    );

                    throw ValidationException::withMessages([
                        'facility_id' => $this->withSuggestions($message, $suggestions),
                    ]);
                }
            }
            $cursor->addDay();
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array{
     *     date: string,
     *     start_time: string,
     *     end_time: string,
     *     facility_id: string|null,
     *     facility_name: string,
     *     training_label: string,
     *     training_start: string,
     *     training_end: string,
     *     rental_id: string,
     *     rental_label: string,
     *     suggestions: list<string>
     * }
     */
    private function conflictRow(
        array $snapshot,
        string $facilityId,
        string $facilityName,
        RentalBooking $rental,
        Carbon $rentalStart,
        Carbon $rentalEnd,
        string $trainingLabel,
        Carbon $trainingStart,
        Carbon $trainingEnd,
        bool $includeCustomerNames,
    ): array {
        $overlapStart = $rentalStart->greaterThan($trainingStart) ? $rentalStart : $trainingStart;
        $overlapEnd = $rentalEnd->lessThan($trainingEnd) ? $rentalEnd : $trainingEnd;

        return [
            'date' => $rentalStart->toDateString(),
            'start_time' => $overlapStart->format('H:i'),
            'end_time' => $overlapEnd->format('H:i'),
            'facility_id' => $facilityId,
            'facility_name' => $facilityName,
            'training_label' => $trainingLabel,
            'training_start' => $trainingStart->format('H:i'),
            'training_end' => $trainingEnd->format('H:i'),
            'rental_id' => $rental->id,
            'rental_label' => $includeCustomerNames && filled($rental->customer_name)
                ? 'Ενοικίαση · '.$rental->customer_name
                : 'Ενοικίαση',
            'suggestions' => $this->suggestions($snapshot, $facilityId, $rentalStart, $rentalEnd),
        ];
    }

    /**
     * @return array{
     *     facilities: Collection<int, Facility>,
     *     facilityNames: array<string, string>,
     *     trainings: Collection<int, Training>,
     *     slots: Collection<int, ScheduleSlot>,
     *     rentals: Collection<int, RentalBooking>,
     *     matches: Collection<int, SportMatch>
     * }
     */
    private function snapshot(
        string $clubId,
        Carbon $from,
        Carbon $to,
        ?string $ignoreRentalId = null,
        ?string $ignoreTrainingId = null,
        ?string $ignoreSlotId = null,
    ): array {
        $facilities = Facility::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->orderBy('name')
            ->get(['id', 'name', 'is_rentable']);

        $trainings = Training::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->where('status', '!=', 'cancelled')
            ->whereBetween('starts_at', [$from->copy()->subDay(), $to])
            ->when($ignoreTrainingId, fn ($query) => $query->where('id', '!=', $ignoreTrainingId))
            ->orderBy('starts_at')
            ->get(['id', 'facility_id', 'title', 'notes', 'starts_at', 'ends_at', 'status', 'meta', 'academy_class_id']);

        $slots = ScheduleSlot::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->when($ignoreSlotId, fn ($query) => $query->where('id', '!=', $ignoreSlotId))
            ->orderBy('weekday')
            ->orderBy('starts_at')
            ->get(['id', 'facility_id', 'weekday', 'starts_at', 'ends_at', 'title', 'meta']);

        $rentals = RentalBooking::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->where('status', '!=', 'cancelled')
            ->whereBetween('starts_at', [$from->copy()->subDay(), $to])
            ->when($ignoreRentalId, fn ($query) => $query->where('id', '!=', $ignoreRentalId))
            ->orderBy('starts_at')
            ->get(['id', 'facility_id', 'customer_name', 'starts_at', 'ends_at', 'status', 'meta']);

        $matches = SportMatch::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->where('status', '!=', 'cancelled')
            ->whereBetween('starts_at', [$from->copy()->subDay(), $to])
            ->orderBy('starts_at')
            ->get(['id', 'starts_at', 'venue', 'home_away', 'status', 'meta']);

        return [
            'facilities' => $facilities,
            'facilityNames' => $facilities->pluck('name', 'id')->all(),
            'trainings' => $trainings,
            'slots' => $slots,
            'rentals' => $rentals,
            'matches' => $matches,
        ];
    }

    /**
     * @param  Collection<int, Facility>  $facilities
     */
    private function rentalFacilityId(RentalBooking $rental, Collection $facilities): ?string
    {
        if (is_string($rental->facility_id) && $facilities->contains('id', $rental->facility_id)) {
            return $rental->facility_id;
        }

        $meta = is_array($rental->meta) ? $rental->meta : [];
        $name = trim((string) ($meta['facilityName'] ?? $meta['facility_name'] ?? ''));

        return $this->facilityIdByName($name, $facilities);
    }

    /**
     * @param  Collection<int, Facility>  $facilities
     */
    private function trainingFacilityId(Training $training, Collection $facilities): ?string
    {
        $meta = is_array($training->meta) ? $training->meta : [];
        $facilityName = is_string($training->facility_id)
            ? $facilities->firstWhere('id', $training->facility_id)?->name
            : null;
        $label = Training::locationLabel($training->title, $meta, $facilityName);
        if ($label === '—') {
            $label = trim((string) $training->notes);
        }

        return $this->resolveFacilityId($training->facility_id, $label === '—' ? null : $label, $facilities);
    }

    /**
     * @param  Collection<int, Facility>  $facilities
     */
    private function slotFacilityId(ScheduleSlot $slot, Collection $facilities): ?string
    {
        $meta = is_array($slot->meta) ? $slot->meta : [];
        $location = trim((string) ($meta['location'] ?? $slot->title ?? ''));

        return $this->resolveFacilityId($slot->facility_id, $location !== '' ? $location : null, $facilities);
    }

    /**
     * @param  Collection<int, Facility>  $facilities
     */
    private function matchFacilityId(SportMatch $match, Collection $facilities): ?string
    {
        $meta = is_array($match->meta) ? $match->meta : [];
        $facilityId = isset($meta['facility_id']) ? (string) $meta['facility_id'] : null;
        $location = trim((string) ($meta['location'] ?? $match->venue ?? ''));

        return $this->resolveFacilityId($facilityId, $location !== '' ? $location : null, $facilities);
    }

    /**
     * @param  Collection<int, Facility>  $facilities
     */
    private function resolveFacilityId(?string $facilityId, ?string $location, Collection $facilities): ?string
    {
        if (is_string($facilityId) && $facilityId !== '' && $facilities->contains('id', $facilityId)) {
            return $facilityId;
        }

        return $this->facilityIdByName((string) $location, $facilities);
    }

    /**
     * @param  Collection<int, Facility>  $facilities
     */
    private function facilityIdByName(string $name, Collection $facilities): ?string
    {
        $needle = $this->normalizeCourtName($name);
        if ($needle === '' || Training::isLegacyPlaceholder($name)) {
            return null;
        }

        $match = $facilities->first(
            fn (Facility $facility) => $this->normalizeCourtName((string) $facility->name) === $needle
        );

        return $match?->id;
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function rentalWindow(RentalBooking $rental): array
    {
        $start = $rental->starts_at?->copy() ?? now();
        $end = $rental->ends_at?->copy() ?? $start->copy()->addHour();

        return [$start, $this->normalizedEnd($start, $end)];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function trainingWindow(Training $training): array
    {
        $start = $training->starts_at?->copy() ?? now();
        $end = $training->ends_at?->copy() ?? $start->copy()->addHour();

        return [$start, $this->normalizedEnd($start, $end)];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function slotWindow(ScheduleSlot $slot, string $date): array
    {
        $startTime = $this->clock($slot->starts_at) ?: '18:00';
        $endTime = $this->clock($slot->ends_at) ?: Carbon::parse($date.' '.$startTime)->addMinutes(90)->format('H:i');

        return $this->clockWindow($date, $startTime, $endTime);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function clockWindow(string $date, string $startTime, string $endTime): array
    {
        $start = Carbon::parse($date.' '.$startTime);
        $end = Carbon::parse($date.' '.$endTime);

        return [$start, $this->normalizedEnd($start, $end)];
    }

    private function normalizedEnd(Carbon $start, Carbon $end): Carbon
    {
        $normalized = $end->copy();
        if ($normalized->lte($start)) {
            $normalized->addDay();
        }

        return $normalized;
    }

    private function overlaps(Carbon $leftStart, Carbon $leftEnd, Carbon $rightStart, Carbon $rightEnd): bool
    {
        return $leftStart->lt($rightEnd) && $rightStart->lt($leftEnd);
    }

    private function trainingLabel(Training $training): string
    {
        $meta = is_array($training->meta) ? $training->meta : [];
        $className = trim((string) ($meta['class_name'] ?? ''));
        if ($className !== '') {
            return 'Προπόνηση · '.$className;
        }

        $title = trim((string) $training->title);

        return $title !== '' && ! Training::isLegacyPlaceholder($title) ? $title : 'Προπόνηση';
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array{label: string, start: Carbon, end: Carbon}|null
     */
    private function trainingBlocker(array $snapshot, string $facilityId, Carbon $startsAt, Carbon $endsAt): ?array
    {
        foreach ($snapshot['trainings'] as $training) {
            if ($this->trainingFacilityId($training, $snapshot['facilities']) !== $facilityId) {
                continue;
            }
            [$start, $end] = $this->trainingWindow($training);
            if ($this->overlaps($startsAt, $endsAt, $start, $end)) {
                return [
                    'label' => $this->trainingLabel($training),
                    'start' => $start,
                    'end' => $end,
                ];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array{label: string, start: Carbon, end: Carbon}|null
     */
    private function slotBlocker(array $snapshot, string $facilityId, Carbon $startsAt, Carbon $endsAt): ?array
    {
        foreach ($snapshot['slots'] as $slot) {
            if ($this->slotFacilityId($slot, $snapshot['facilities']) !== $facilityId) {
                continue;
            }
            if ((int) $slot->weekday !== (int) $startsAt->dayOfWeek) {
                continue;
            }
            [$start, $end] = $this->slotWindow($slot, $startsAt->toDateString());
            if ($this->overlaps($startsAt, $endsAt, $start, $end)) {
                return [
                    'label' => 'προπόνηση τμήματος',
                    'start' => $start,
                    'end' => $end,
                ];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array{start: Carbon, end: Carbon}|null
     */
    private function rentalBlocker(array $snapshot, string $facilityId, Carbon $startsAt, Carbon $endsAt): ?array
    {
        foreach ($snapshot['rentals'] as $rental) {
            if ($this->rentalFacilityId($rental, $snapshot['facilities']) !== $facilityId) {
                continue;
            }
            [$start, $end] = $this->rentalWindow($rental);
            if ($this->overlaps($startsAt, $endsAt, $start, $end)) {
                return ['start' => $start, 'end' => $end];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return list<string>
     */
    private function suggestions(array $snapshot, string $facilityId, Carbon $startsAt, Carbon $endsAt): array
    {
        $duration = max(30, $startsAt->diffInMinutes($endsAt));
        $suggestions = [];

        foreach ($snapshot['facilities'] as $facility) {
            if ($facility->id === $facilityId) {
                continue;
            }
            if ($this->courtIsFree($snapshot, $facility->id, $startsAt, $endsAt)) {
                $suggestions[] = sprintf(
                    'Ελεύθερο γήπεδο: %s %s–%s',
                    $facility->name,
                    $startsAt->format('H:i'),
                    $endsAt->format('H:i'),
                );
            }
            if (count($suggestions) >= 2) {
                break;
            }
        }

        $facilityName = $snapshot['facilityNames'][$facilityId] ?? 'Γήπεδο';
        $sameCourt = $this->freeTimesOnCourt($snapshot, $facilityId, $startsAt, $duration);
        foreach ($sameCourt as $window) {
            $suggestions[] = sprintf(
                'Ελεύθερη ώρα: %s %s–%s',
                $facilityName,
                $window['start']->format('H:i'),
                $window['end']->format('H:i'),
            );
            if (count($suggestions) >= 4) {
                break;
            }
        }

        return $suggestions;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return list<array{start: Carbon, end: Carbon}>
     */
    private function freeTimesOnCourt(array $snapshot, string $facilityId, Carbon $startsAt, int $duration): array
    {
        $found = [];
        $dayStart = $startsAt->copy()->startOfDay()->setTime(8, 0);
        $dayEnd = $startsAt->copy()->startOfDay()->setTime(23, 0);
        $cursor = $startsAt->copy()->addMinutes($duration);

        while ($cursor->copy()->addMinutes($duration)->lte($dayEnd) && count($found) < 2) {
            $end = $cursor->copy()->addMinutes($duration);
            if ($this->courtIsFree($snapshot, $facilityId, $cursor, $end)) {
                $found[] = ['start' => $cursor->copy(), 'end' => $end];
            }
            $cursor->addMinutes(30);
        }

        $cursor = $dayStart->copy();
        while ($cursor->copy()->addMinutes($duration)->lte($startsAt) && count($found) < 2) {
            $end = $cursor->copy()->addMinutes($duration);
            if ($this->courtIsFree($snapshot, $facilityId, $cursor, $end)) {
                $found[] = ['start' => $cursor->copy(), 'end' => $end];
            }
            $cursor->addMinutes(30);
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function courtIsFree(array $snapshot, string $facilityId, Carbon $startsAt, Carbon $endsAt): bool
    {
        if ($this->trainingBlocker($snapshot, $facilityId, $startsAt, $endsAt) !== null) {
            return false;
        }
        if ($this->slotBlocker($snapshot, $facilityId, $startsAt, $endsAt) !== null) {
            return false;
        }
        if ($this->rentalBlocker($snapshot, $facilityId, $startsAt, $endsAt) !== null) {
            return false;
        }

        foreach ($snapshot['matches'] as $match) {
            if ($match->home_away === 'away') {
                continue;
            }
            if ($this->matchFacilityId($match, $snapshot['facilities']) !== $facilityId) {
                continue;
            }
            $start = $match->starts_at?->copy();
            if (! $start) {
                continue;
            }
            $end = $start->copy()->addHours(2);
            if ($this->overlaps($startsAt, $endsAt, $start, $end)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $suggestions
     */
    private function withSuggestions(string $message, array $suggestions): string
    {
        if ($suggestions === []) {
            return $message.' Δεν βρέθηκε ελεύθερο γήπεδο ή ώρα για πρόταση.';
        }

        return $message.' Πρόταση: '.implode(' · ', $suggestions).'.';
    }

    private function normalizeCourtName(string $name): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($name));

        return mb_strtolower(is_string($collapsed) ? $collapsed : trim($name));
    }

    private function clock(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $raw = (string) $value;
        if (preg_match('/^(\d{1,2}):(\d{2})/', $raw, $matches) !== 1) {
            return null;
        }

        return sprintf('%02d:%s', (int) $matches[1], $matches[2]);
    }
}
