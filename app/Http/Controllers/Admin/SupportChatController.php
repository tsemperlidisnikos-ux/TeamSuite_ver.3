<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\PlatformChatThread;
use App\Services\Platform\PlatformChatService;
use App\Support\PlatformChatAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SupportChatController extends Controller
{
    public function __construct(private PlatformChatService $chat) {}

    public function index(Request $request): Response
    {
        $club = $this->club($request);
        PlatformChatAccess::denyUnlessAllowed($request->user(), $club);

        return Inertia::render('Admin/SupportChat/Index', [
            'topics' => $this->chat->topics(),
            'threads' => $this->chat->threadsForClub($club, $request->user()),
            'thread' => null,
        ]);
    }

    public function show(Request $request, string $id): Response
    {
        $club = $this->club($request);
        PlatformChatAccess::denyUnlessAllowed($request->user(), $club);
        $thread = $this->clubThread($club, $id);

        return Inertia::render('Admin/SupportChat/Index', [
            'topics' => $this->chat->topics(),
            'threads' => $this->chat->threadsForClub($club, $request->user()),
            'thread' => $this->chat->threadDetail($thread, $request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $club = $this->club($request);
        PlatformChatAccess::denyUnlessAllowed($request->user(), $club);

        $data = $request->validate([
            'topic' => ['required', 'string', Rule::in($this->chat->topicIds())],
            'subject' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:4000'],
        ]);

        $thread = $this->chat->openThread(
            $club,
            $request->user(),
            $data['topic'],
            $data['subject'],
            $data['body'],
        );

        return redirect()
            ->route('admin.support-chat.show', $thread->id)
            ->with('success', 'Η συνομιλία άνοιξε.');
    }

    public function reply(Request $request, string $id): RedirectResponse
    {
        $club = $this->club($request);
        PlatformChatAccess::denyUnlessAllowed($request->user(), $club);
        $thread = $this->clubThread($club, $id);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:4000'],
        ]);

        $this->chat->reply($thread, $request->user(), $data['body']);

        return back()->with('success', 'Το μήνυμα στάλθηκε.');
    }

    public function close(Request $request, string $id): RedirectResponse
    {
        $club = $this->club($request);
        PlatformChatAccess::denyUnlessAllowed($request->user(), $club);
        $thread = $this->clubThread($club, $id);
        $this->chat->close($thread);

        return back()->with('success', 'Η συνομιλία έκλεισε.');
    }

    private function club(Request $request): Club
    {
        $club = $request->attributes->get('currentClub') ?? $request->user()?->activeClub;
        abort_unless($club instanceof Club, 403, 'Δεν έχει οριστεί ενεργός σύλλογος.');

        return $club;
    }

    private function clubThread(Club $club, string $id): PlatformChatThread
    {
        return PlatformChatThread::query()
            ->where('club_id', $club->id)
            ->whereKey($id)
            ->firstOrFail();
    }
}
