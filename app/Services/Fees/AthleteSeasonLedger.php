<?php

namespace App\Services\Fees;

use App\Models\AthleteTransaction;
use App\Models\Attendance;
use Illuminate\Support\Collection;

class AthleteSeasonLedger
{
    /** @var list<int> */
    public const SEASON_MONTHS = [8, 9, 10, 11, 12, 1, 2, 3, 4, 5, 6, 7];

    /** @var array<int, string> */
    private const MONTH_LABELS = [
        1 => 'Ιανουάριος',
        2 => 'Φεβρουάριος',
        3 => 'Μάρτιος',
        4 => 'Απρίλιος',
        5 => 'Μάιος',
        6 => 'Ιούνιος',
        7 => 'Ιούλιος',
        8 => 'Αύγουστος',
        9 => 'Σεπτέμβριος',
        10 => 'Οκτώβριος',
        11 => 'Νοέμβριος',
        12 => 'Δεκέμβριος',
    ];

    public function currentSeasonStart(): int
    {
        return $this->seasonStartFromPeriod((int) now()->month, (int) now()->year);
    }

    public function seasonStartFromPeriod(int $month, int $year): int
    {
        return $month >= 8 ? $year : $year - 1;
    }

    public function seasonLabel(int $seasonStart): string
    {
        return sprintf('%d-%02d', $seasonStart, ($seasonStart + 1) % 100);
    }

    public function resolveSeasonStart(mixed $requested): int
    {
        $seasonStart = (int) $requested;

        if ($seasonStart < 2000 || $seasonStart > 2100) {
            return $this->currentSeasonStart();
        }

        return $seasonStart;
    }

    /**
     * @return list<array{month: int, year: int}>
     */
    public function seasonPeriods(int $seasonStart): array
    {
        return array_map(
            fn (int $month) => [
                'month' => $month,
                'year' => $month >= 8 ? $seasonStart : $seasonStart + 1,
            ],
            self::SEASON_MONTHS,
        );
    }

    /**
     * @return array{
     *     season_start: int,
     *     season_label: string,
     *     rows: list<array<string, mixed>>,
     *     totals: array{charge: float, payment: float, balance: float, present: int, absent: int}
     * }
     */
    public function forAthlete(string $clubId, string $athleteId, int $seasonStart): array
    {
        $periods = $this->seasonPeriods($seasonStart);

        $transactions = AthleteTransaction::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->where('athlete_id', $athleteId)
            ->where(function ($query) use ($periods) {
                foreach ($periods as $index => $period) {
                    $method = $index === 0 ? 'where' : 'orWhere';
                    $query->{$method}(function ($inner) use ($period) {
                        $inner->where('month', $period['month'])->where('year', $period['year']);
                    });
                }
            })
            ->get(['id', 'type', 'amount', 'month', 'year']);

        $attendance = Attendance::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->where('athlete_id', $athleteId)
            ->whereNotNull('attended_on')
            ->whereBetween('attended_on', [
                sprintf('%d-08-01', $seasonStart),
                sprintf('%d-07-31', $seasonStart + 1),
            ])
            ->get(['attended_on', 'status']);

        $rows = $this->buildMonthRows($seasonStart, $transactions, $attendance);

        return [
            'season_start' => $seasonStart,
            'season_label' => $this->seasonLabel($seasonStart),
            'rows' => $rows,
            'totals' => $this->totals($rows),
        ];
    }

    /**
     * @param  Collection<int, AthleteTransaction>  $seasonTx
     * @param  Collection<int, Attendance>  $attendance
     * @return list<array<string, mixed>>
     */
    public function buildMonthRows(int $seasonStart, Collection $seasonTx, Collection $attendance): array
    {
        $rows = [];

        foreach (self::SEASON_MONTHS as $month) {
            $year = $month >= 8 ? $seasonStart : $seasonStart + 1;
            $monthTx = $seasonTx->filter(
                fn (AthleteTransaction $tx) => (int) $tx->month === $month && (int) $tx->year === $year
            );
            $charge = (float) $monthTx->where('type', 'charge')->sum('amount');
            $payment = (float) $monthTx->where('type', 'payment')->sum('amount');
            $prefix = sprintf('%d-%02d', $year, $month);
            $monthAttendance = $attendance->filter(
                fn (Attendance $row) => optional($row->attended_on)?->format('Y-m') === $prefix
            );
            $present = $monthAttendance->filter(
                fn (Attendance $row) => in_array($row->status, ['present', 'late'], true)
            )->count();
            $absent = $monthAttendance->filter(
                fn (Attendance $row) => in_array($row->status, ['absent', 'excused'], true)
            )->count();

            $rows[] = [
                'month' => $month,
                'year' => $year,
                'label' => (self::MONTH_LABELS[$month] ?? (string) $month).' '.$year,
                'charge' => round($charge, 2),
                'payment' => round($payment, 2),
                'balance' => round($charge - $payment, 2),
                'trainings' => $monthAttendance->count(),
                'present' => $present,
                'absent' => $absent,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{charge: float, payment: float, balance: float, present: int, absent: int}
     */
    public function totals(array $rows): array
    {
        $charge = 0.0;
        $payment = 0.0;
        $present = 0;
        $absent = 0;

        foreach ($rows as $row) {
            $charge += (float) ($row['charge'] ?? 0);
            $payment += (float) ($row['payment'] ?? 0);
            $present += (int) ($row['present'] ?? 0);
            $absent += (int) ($row['absent'] ?? 0);
        }

        return [
            'charge' => round($charge, 2),
            'payment' => round($payment, 2),
            'balance' => round($charge - $payment, 2),
            'present' => $present,
            'absent' => $absent,
        ];
    }
}
