<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithClubResource;
use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\ClubActivityLog;
use App\Models\User;
use App\Services\Audit\ClubActivityLogExporter;
use App\Support\Roles;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClubActivityController extends Controller
{
    use InteractsWithClubResource;

    public function index(Request $request): Response
    {
        $club = $this->assertCanViewActivity($request);
        $clubId = $club->id;

        $userId = trim((string) $request->query('user_id', ''));
        $action = trim((string) $request->query('action', ''));
        $q = trim((string) $request->query('q', ''));
        $date = trim((string) $request->query('date', ''));

        $users = User::query()
            ->whereHas('clubs', fn ($query) => $query->where('clubs.id', $clubId))
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn (User $u) => [
                'id' => (string) $u->id,
                'name' => $u->name,
                'email' => $u->email,
            ])
            ->values();

        $query = ClubActivityLog::query()
            ->with('user:id,name,email')
            ->where('club_id', $clubId)
            ->when($userId !== '', fn ($builder) => $builder->where('user_id', $userId))
            ->when($action !== '', fn ($builder) => $builder->where('action', $action))
            ->when($date !== '', function ($builder) use ($date) {
                $builder->whereDate('occurred_at', $date);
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
            'actor_role' => is_array($row->meta) ? ($row->meta['actor_role'] ?? null) : null,
        ]);

        $actions = ClubActivityLog::query()
            ->where('club_id', $clubId)
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->values();

        return Inertia::render('Admin/Activity/Index', [
            'club' => ['id' => $club->id, 'name' => $club->name],
            'groups' => $this->groupByDate($rows),
            'users' => $users,
            'actions' => $actions,
            'filters' => [
                'user_id' => $userId,
                'action' => $action,
                'date' => $date,
                'q' => $q,
            ],
        ]);
    }

    public function export(Request $request, ClubActivityLogExporter $exporter): StreamedResponse
    {
        $club = $this->assertCanViewActivity($request);

        $rows = $exporter->queryRows(
            clubId: $club->id,
            userId: trim((string) $request->query('user_id', '')) ?: null,
            action: trim((string) $request->query('action', '')) ?: null,
            date: trim((string) $request->query('date', '')) ?: null,
            q: trim((string) $request->query('q', '')) ?: null,
        );

        $csv = $exporter->toCsv($rows);
        $filename = 'club-activity-'.$club->slug.'-'.now()->format('Y-m-d_H-i').'.csv';

        return response()->streamDownload(function () use ($csv) {
            echo $csv;
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function assertCanViewActivity(Request $request): Club
    {
        $club = $request->attributes->get('currentClub') ?? $request->user()?->activeClub;
        abort_unless($club instanceof Club, 403);

        $role = $request->user()?->roleInClub($club);
        abort_unless(
            Roles::canViewClubActivity((bool) $request->user()?->is_platform_admin, $role),
            403,
            'Μόνο διαχειριστής ή γραμματεία μπορούν να δουν το ημερολόγιο κινήσεων.',
        );

        return $club;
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
