<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\PlatformChatThread;
use App\Services\Platform\PlatformChatService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SupportChatController extends Controller
{
    public function __construct(private PlatformChatService $chat) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        return Inertia::render('Platform/Chat', [
            'threads' => $this->chat->threadsForPlatform($request->user()),
            'thread' => null,
        ]);
    }

    public function show(Request $request, string $id): Response
    {
        abort_unless($request->user()?->is_platform_admin, 403);
        $thread = PlatformChatThread::query()->findOrFail($id);

        return Inertia::render('Platform/Chat', [
            'threads' => $this->chat->threadsForPlatform($request->user()),
            'thread' => $this->chat->threadDetail($thread, $request->user()),
        ]);
    }

    public function reply(Request $request, string $id): RedirectResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);
        $thread = PlatformChatThread::query()->findOrFail($id);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:4000'],
        ]);

        $this->chat->reply($thread, $request->user(), $data['body']);

        return back()->with('success', 'Το μήνυμα στάλθηκε.');
    }

    public function close(Request $request, string $id): RedirectResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);
        $thread = PlatformChatThread::query()->findOrFail($id);
        $this->chat->close($thread);

        return back()->with('success', 'Η συνομιλία έκλεισε.');
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        abort_unless($request->user()?->is_platform_admin, 403);
        $thread = PlatformChatThread::query()->findOrFail($id);
        $this->chat->delete($thread);

        return redirect()
            ->route('platform.chat.index')
            ->with('success', 'Η συνομιλία διαγράφηκε.');
    }
}
