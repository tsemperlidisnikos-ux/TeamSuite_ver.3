<?php

namespace App\Services\Platform;

use App\Models\Club;
use App\Models\PlatformChatMessage;
use App\Models\PlatformChatRead;
use App\Models\PlatformChatThread;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PlatformChatService
{
    /**
     * @return list<array{id: string, label: string}>
     */
    public function topics(): array
    {
        return [
            ['id' => 'technical', 'label' => 'Τεχνικό θέμα'],
            ['id' => 'license', 'label' => 'Άδεια / πακέτο'],
            ['id' => 'accounts', 'label' => 'Λογαριασμοί χρηστών'],
            ['id' => 'finance', 'label' => 'Οικονομικά'],
            ['id' => 'rentals', 'label' => 'Ενοικιάσεις'],
            ['id' => 'other', 'label' => 'Άλλο'],
        ];
    }

    /**
     * @return list<string>
     */
    public function topicIds(): array
    {
        return array_column($this->topics(), 'id');
    }

    public function topicLabel(string $topic): string
    {
        foreach ($this->topics() as $item) {
            if ($item['id'] === $topic) {
                return $item['label'];
            }
        }

        return $topic;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function threadsForClub(Club $club, User $viewer): array
    {
        return PlatformChatThread::query()
            ->where('club_id', $club->id)
            ->with(['club:id,name', 'messages' => fn ($query) => $query->latest()->limit(1)->with('user:id,name,is_platform_admin')])
            ->orderByDesc('last_message_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (PlatformChatThread $thread) => $this->threadSummary($thread, $viewer))
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function threadsForPlatform(User $viewer): array
    {
        return PlatformChatThread::query()
            ->with(['club:id,name', 'messages' => fn ($query) => $query->latest()->limit(1)->with('user:id,name,is_platform_admin')])
            ->orderByDesc('last_message_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (PlatformChatThread $thread) => $this->threadSummary($thread, $viewer))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function threadDetail(PlatformChatThread $thread, User $viewer): array
    {
        $thread->load(['club:id,name', 'messages.user:id,name,is_platform_admin']);
        $this->markRead($thread, $viewer);

        return [
            ...$this->threadSummary($thread, $viewer),
            'messages' => $thread->messages
                ->sortBy('created_at')
                ->values()
                ->map(fn (PlatformChatMessage $message) => [
                    'id' => $message->id,
                    'body' => $message->body,
                    'created_at' => optional($message->created_at)?->toIso8601String(),
                    'author_name' => $message->user?->name ?: 'Χρήστης',
                    'from_platform' => (bool) $message->user?->is_platform_admin,
                    'mine' => (int) $message->user_id === (int) $viewer->id,
                ])
                ->all(),
        ];
    }

    public function openThread(Club $club, User $author, string $topic, string $subject, string $body): PlatformChatThread
    {
        $thread = PlatformChatThread::query()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'created_by' => $author->id,
            'topic' => $topic,
            'subject' => $subject,
            'status' => PlatformChatThread::STATUS_OPEN,
            'last_message_at' => now(),
        ]);

        $this->storeMessage($thread, $author, $body);

        return $thread;
    }

    public function reply(PlatformChatThread $thread, User $author, string $body): PlatformChatMessage
    {
        if ($thread->status !== PlatformChatThread::STATUS_OPEN) {
            $thread->forceFill(['status' => PlatformChatThread::STATUS_OPEN])->save();
        }

        return $this->storeMessage($thread, $author, $body);
    }

    public function close(PlatformChatThread $thread): void
    {
        $thread->forceFill(['status' => PlatformChatThread::STATUS_CLOSED])->save();
    }

    public function delete(PlatformChatThread $thread): void
    {
        DB::transaction(function () use ($thread): void {
            PlatformChatRead::query()->where('thread_id', $thread->id)->delete();
            PlatformChatMessage::query()->where('thread_id', $thread->id)->delete();
            $thread->delete();
        });
    }

    public function unreadCountForClub(User $user, Club $club): int
    {
        return $this->unreadCount(
            $user,
            PlatformChatThread::query()->where('club_id', $club->id)->pluck('id'),
        );
    }

    public function unreadCountForPlatform(User $user): int
    {
        return $this->unreadCount($user, PlatformChatThread::query()->pluck('id'));
    }

    public function markRead(PlatformChatThread $thread, User $user): void
    {
        PlatformChatRead::query()->updateOrCreate(
            [
                'thread_id' => $thread->id,
                'user_id' => $user->id,
            ],
            ['last_read_at' => now()],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function threadSummary(PlatformChatThread $thread, User $viewer): array
    {
        $last = $thread->relationLoaded('messages')
            ? $thread->messages->sortByDesc('created_at')->first()
            : $thread->messages()->with('user:id,name,is_platform_admin')->latest()->first();

        return [
            'id' => $thread->id,
            'club_id' => $thread->club_id,
            'club_name' => $thread->club?->name,
            'topic' => $thread->topic,
            'topic_label' => $this->topicLabel((string) $thread->topic),
            'subject' => $thread->subject,
            'status' => $thread->status,
            'last_message_at' => optional($thread->last_message_at)?->toIso8601String(),
            'last_message' => $last?->body,
            'unread' => $this->threadIsUnread($thread, $viewer, $last),
        ];
    }

    private function storeMessage(PlatformChatThread $thread, User $author, string $body): PlatformChatMessage
    {
        $message = PlatformChatMessage::query()->create([
            'id' => (string) Str::uuid(),
            'thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => $body,
        ]);

        $thread->forceFill(['last_message_at' => $message->created_at ?? now()])->save();
        $this->markRead($thread, $author);

        return $message;
    }

    /**
     * @param  Collection<int, string>  $threadIds
     */
    private function unreadCount(User $user, Collection $threadIds): int
    {
        if ($threadIds->isEmpty()) {
            return 0;
        }

        $reads = PlatformChatRead::query()
            ->where('user_id', $user->id)
            ->whereIn('thread_id', $threadIds)
            ->pluck('last_read_at', 'thread_id');

        $count = 0;
        foreach ($threadIds as $threadId) {
            $lastRead = $reads[$threadId] ?? null;
            $query = PlatformChatMessage::query()
                ->where('thread_id', $threadId)
                ->where('user_id', '!=', $user->id);

            if ($lastRead) {
                $query->where('created_at', '>', $lastRead);
            }

            if ($query->exists()) {
                $count++;
            }
        }

        return $count;
    }

    private function threadIsUnread(PlatformChatThread $thread, User $viewer, ?PlatformChatMessage $last): bool
    {
        if (! $last || (int) $last->user_id === (int) $viewer->id) {
            return false;
        }

        $read = PlatformChatRead::query()
            ->where('thread_id', $thread->id)
            ->where('user_id', $viewer->id)
            ->first();

        if (! $read) {
            return true;
        }

        return $last->created_at !== null && $last->created_at->gt($read->last_read_at);
    }
}
