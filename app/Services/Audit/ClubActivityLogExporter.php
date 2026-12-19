<?php

namespace App\Services\Audit;

use App\Models\Club;
use App\Models\ClubActivityLog;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class ClubActivityLogExporter
{
    /**
     * @return Collection<int, ClubActivityLog>
     */
    public function queryRows(
        ?string $clubId,
        ?string $userId = null,
        ?string $action = null,
        ?string $date = null,
        ?string $q = null,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        int $limit = 50_000,
    ): Collection {
        return ClubActivityLog::query()
            ->with('user:id,name,email')
            ->when($clubId, fn ($q) => $q->where('club_id', $clubId))
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->when($action, fn ($q) => $q->where('action', $action))
            ->when($date, fn ($q) => $q->whereDate('occurred_at', $date))
            ->when($from, fn ($q) => $q->where('occurred_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('occurred_at', '<=', $to))
            ->when($q, function ($builder) use ($q) {
                $like = '%'.$q.'%';
                $op = config('database.default') === 'pgsql' ? 'ilike' : 'like';
                $builder->where(function ($w) use ($like, $op) {
                    $w->where('summary', $op, $like)
                        ->orWhere('description', $op, $like);
                });
            })
            ->orderBy('occurred_at')
            ->limit($limit)
            ->get();
    }

    /**
     * @param  Collection<int, ClubActivityLog>  $rows
     */
    public function toCsv(Collection $rows): string
    {
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, [
            'occurred_at',
            'date',
            'time',
            'user_name',
            'user_email',
            'action',
            'summary',
            'description',
            'subject_type',
            'subject_id',
            'ip_address',
            'impersonator',
            'kind',
            'path',
            'result',
            'changes',
        ], ';');

        $tz = config('app.timezone');
        foreach ($rows as $row) {
            $at = $row->occurred_at?->timezone($tz);
            $meta = is_array($row->meta) ? $row->meta : [];
            fputcsv($fh, [
                $at?->toIso8601String() ?? '',
                $at?->format('Y-m-d') ?? '',
                $at?->format('H:i:s') ?? '',
                $row->user?->name ?? 'Σύστημα',
                $row->user?->email ?? '',
                $row->action,
                $row->summary,
                $row->description,
                $row->subject_type ?? '',
                $row->subject_id ?? '',
                $row->ip_address ?? '',
                $meta['impersonator_name'] ?? '',
                $meta['kind'] ?? '',
                $meta['path'] ?? '',
                $meta['result'] ?? '',
                isset($meta['changes']) ? json_encode($meta['changes'], JSON_UNESCAPED_UNICODE) : '',
            ], ';');
        }

        rewind($fh);
        $csv = stream_get_contents($fh) ?: '';
        fclose($fh);

        return $csv;
    }

    /**
     * Write yesterday's (or given day's) activity for one club under storage/app/club-activity/...
     */
    public function writeDailyFile(Club $club, CarbonInterface $day): ?string
    {
        $from = $day->copy()->startOfDay();
        $to = $day->copy()->endOfDay();
        $rows = $this->queryRows(
            clubId: (string) $club->id,
            from: $from,
            to: $to,
        );

        if ($rows->isEmpty()) {
            return null;
        }

        $slug = $club->slug ?: (string) $club->id;
        $path = 'club-activity/'.$slug.'/'.$day->format('Y-m-d').'.csv';
        Storage::disk('local')->put($path, $this->toCsv($rows));

        return $path;
    }
}
