<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithClubResource;
use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\AthleteDocument;
use App\Models\Club;
use App\Services\Documents\AthleteDocumentService;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AthleteDocumentController extends Controller
{
    use InteractsWithClubResource;

    public function __construct(
        private readonly AthleteDocumentService $documents,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorizeReview($request);

        $status = $request->query('status', AthleteDocument::STATUS_PENDING);
        if (! in_array($status, ['pending', 'approved', 'rejected', 'all'], true)) {
            $status = AthleteDocument::STATUS_PENDING;
        }

        $rows = AthleteDocument::query()->withoutGlobalScopes()
            ->where('club_id', $this->clubId($request))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->orderByDesc('created_at')
            ->limit(200)
            ->get();

        $athletes = Athlete::query()->withoutGlobalScopes()
            ->whereIn('id', $rows->pluck('athlete_id')->unique()->filter())
            ->get(['id', 'first_name', 'last_name'])
            ->keyBy('id');

        return Inertia::render('Admin/AthleteDocuments/Index', [
            'filters' => ['status' => $status],
            'rows' => $rows->map(function (AthleteDocument $document) use ($athletes) {
                $athlete = $athletes->get($document->athlete_id);

                return [
                    ...$document->toPortalArray(),
                    'athlete_name' => $athlete
                        ? trim($athlete->last_name.' '.$athlete->first_name)
                        : '—',
                    'athlete_url' => $athlete ? route('admin.athletes.show', $athlete->id) : null,
                ];
            })->values(),
            'pending_count' => AthleteDocument::query()->withoutGlobalScopes()
                ->where('club_id', $this->clubId($request))
                ->where('status', AthleteDocument::STATUS_PENDING)
                ->count(),
        ]);
    }

    public function review(Request $request, string $id): RedirectResponse
    {
        $this->authorizeReview($request);

        $document = AthleteDocument::query()->withoutGlobalScopes()
            ->where('club_id', $this->clubId($request))
            ->whereKey($id)
            ->firstOrFail();

        $data = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
            'review_note' => ['nullable', 'string', 'max:500'],
            'expires_on' => ['nullable', 'date'],
        ]);

        $this->documents->review(
            $request->user(),
            $document,
            $data['status'],
            $data['review_note'] ?? null,
            $data['expires_on'] ?? null,
        );

        return back()->with(
            'success',
            $data['status'] === 'approved' ? 'Το έγγραφο εγκρίθηκε.' : 'Το έγγραφο απορρίφθηκε.',
        );
    }

    public function file(Request $request, string $id): StreamedResponse
    {
        $document = AthleteDocument::query()->withoutGlobalScopes()->whereKey($id)->firstOrFail();
        abort_unless($this->documents->userCanAccess($request->user(), $document), 404);
        abort_unless(Storage::disk($document->disk)->exists($document->path), 404);

        return Storage::disk($document->disk)->response(
            $document->path,
            $document->original_name,
            ['Content-Type' => $document->mime ?: 'application/octet-stream'],
        );
    }

    private function authorizeReview(Request $request): void
    {
        $user = $request->user();
        $club = $request->attributes->get('currentClub') ?? $user?->activeClub;
        abort_unless($club instanceof Club, 403);

        $role = $user?->is_platform_admin ? Roles::PLATFORM_ADMIN : $user?->roleInClub($club);
        abort_unless(
            Roles::canReviewAthleteDocuments((bool) $user?->is_platform_admin, $role),
            403,
            'Δεν έχετε δικαίωμα ελέγχου εγγράφων.',
        );
    }
}
