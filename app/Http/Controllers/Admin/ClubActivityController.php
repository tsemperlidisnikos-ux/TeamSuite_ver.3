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
        $kind = trim((string) $request->query('kind', ''));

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
            ->when($kind !== '', fn ($builder) => $builder->ofKind($kind))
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
            ->orderByDesc('id');

        $paginator = $query->paginate(100);
        $rows = collect($paginator->items())->map(fn (ClubActivityLog $row) => $row->toFeedArray());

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
                'kind' => $kind,
            ],
            'pagination' => [
                'page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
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
