<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\ClubActivityLog;
use App\Models\User;
use App\Services\Audit\ClubActivityLogExporter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClubActivityLogController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        $clubId = trim((string) $request->query('club_id', ''));
        $userId = trim((string) $request->query('user_id', ''));
        $action = trim((string) $request->query('action', ''));
        $q = trim((string) $request->query('q', ''));
        $date = trim((string) $request->query('date', ''));

        $clubs = Club::query()
            ->orderBy('name')
            ->get(['id', 'name', 'slug'])
            ->map(fn (Club $c) => ['id' => $c->id, 'name' => $c->name, 'slug' => $c->slug])
            ->values();

        if ($clubId === '' && $clubs->isNotEmpty()) {
            $active = $request->user()?->active_club_id;
            $clubId = $active && $clubs->contains('id', $active)
                ? (string) $active
                : (string) $clubs->first()['id'];
        }

        $users = $clubId !== ''
            ? User::query()
                ->whereHas('clubs', fn ($q) => $q->where('clubs.id', $clubId))
                ->orderBy('name')
                ->get(['id', 'name', 'email'])
                ->map(fn (User $u) => [
                    'id' => (string) $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                ])
                ->values()
            : collect();

        $query = ClubActivityLog::query()
            ->with('user:id,name,email')
            ->when($clubId !== '', fn ($q) => $q->where('club_id', $clubId))
            ->when($userId !== '', fn ($q) => $q->where('user_id', $userId))
            ->when($action !== '', fn ($q) => $q->where('action', $action))
            ->when($date !== '', function ($q) use ($date) {
                $q->whereDate('occurred_at', $date);
            })
            ->when($q !== '', function ($builder) use ($q) {
                $like = '%'.$q.'%';
                $op = config('database.default') === 'pgsql' ? 'ilike' : 'like';
                $builder->where(function ($w) use ($like, $op) {
                    $w->where('summary', $op, $like)
                        ->orWhere('description', $op, $like);
                });
            })
            ->orderByDesc('occurred_at')
            ->limit(500);

        $rows = $query->get()->map(fn (ClubActivityLog $row) => [
            'id' => $row->id,
            'occurred_at' => optional($row->occurred_at)->toIso8601String(),
            'date' => optional($row->occurred_at)?->timezone(config('app.timezone'))->format('Y-m-d'),
            'time' => optional($row->occurred_at)?->timezone(config('app.timezone'))->format('H:i:s'),
            'user_name' => $row->user?->name ?? 'Σύστημα',
            'user_email' => $row->user?->email,
            'action' => $row->action,
            'summary' => $row->summary,
            'description' => $row->description,
            'ip_address' => $row->ip_address,
            'impersonator_name' => is_array($row->meta) ? ($row->meta['impersonator_name'] ?? null) : null,
        ]);

        $groups = $this->groupByDate($rows);

        $actions = ClubActivityLog::query()
            ->when($clubId !== '', fn ($q) => $q->where('club_id', $clubId))
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->values();

        $dailyFiles = $this->listDailyFiles($clubId, $clubs);

        return Inertia::render('Platform/ClubActivityLog', [
            'groups' => $groups,
            'clubs' => $clubs,
            'users' => $users,
            'actions' => $actions,
            'dailyFiles' => $dailyFiles,
            'filters' => [
                'club_id' => $clubId,
                'user_id' => $userId,
                'action' => $action,
                'date' => $date,
                'q' => $q,
            ],
        ]);
    }

    public function export(Request $request, ClubActivityLogExporter $exporter): StreamedResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        $clubId = trim((string) $request->query('club_id', ''));
        abort_if($clubId === '', 422, 'Επιλέξτε σύλλογο.');

        $rows = $exporter->queryRows(
            clubId: $clubId,
            userId: trim((string) $request->query('user_id', '')) ?: null,
            action: trim((string) $request->query('action', '')) ?: null,
            date: trim((string) $request->query('date', '')) ?: null,
            q: trim((string) $request->query('q', '')) ?: null,
        );

        $csv = $exporter->toCsv($rows);
        $filename = 'club-activity-'.$clubId.'-'.now()->format('Y-m-d_H-i').'.csv';

        return response()->streamDownload(function () use ($csv) {
            echo $csv;
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function downloadDaily(Request $request): HttpResponse|StreamedResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        $clubId = trim((string) $request->query('club_id', ''));
        $date = trim((string) $request->query('date', ''));
        abort_if($clubId === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date), 422);

        $club = Club::query()->findOrFail($clubId);
        $slug = $club->slug ?: (string) $club->id;
        $path = 'club-activity/'.$slug.'/'.$date.'.csv';

        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, 'club-activity-'.$slug.'-'.$date.'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  Collection<int, array{id: string, name: string, slug?: string|null}>  $clubs
     * @return list<array{date: string, path: string}>
     */
    private function listDailyFiles(string $clubId, Collection $clubs): array
    {
        if ($clubId === '') {
            return [];
        }
        $club = $clubs->firstWhere('id', $clubId);
        $slug = is_array($club) ? ($club['slug'] ?? $clubId) : $clubId;
        $slug = $slug ?: $clubId;
        $dir = 'club-activity/'.$slug;
        if (! Storage::disk('local')->exists($dir)) {
            return [];
        }

        return collect(Storage::disk('local')->files($dir))
            ->filter(fn (string $path) => str_ends_with($path, '.csv'))
            ->map(function (string $path) {
                $base = basename($path, '.csv');

                return ['date' => $base, 'path' => $path];
            })
            ->sortByDesc('date')
            ->take(30)
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return list<array{date: string, label: string, items: list<array<string, mixed>>}>
     */
    private function groupByDate(Collection $rows): array
    {
        return $rows
            ->groupBy(fn (array $row) => $row['date'] ?? 'unknown')
            ->map(function (Collection $items, string $date) {
                $label = $date;
                try {
                    $label = Carbon::parse($date)->locale('el')->translatedFormat('l d F Y');
                } catch (\Throwable) {
                    // keep raw
                }

                return [
                    'date' => $date,
                    'label' => $label,
                    'items' => $items->values()->all(),
                ];
            })
            ->values()
            ->all();
    }
}
