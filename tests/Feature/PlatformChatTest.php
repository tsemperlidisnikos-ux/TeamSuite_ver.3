<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\PlatformChatThread;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlatformChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_club_admin_can_open_a_thread_and_platform_admin_can_reply(): void
    {
        [$club, $admin] = $this->clubUser(Roles::ADMIN);
        $platform = $this->platformAdmin();

        $this->actingAs($admin)
            ->post(route('admin.support-chat.store'), [
                'topic' => 'technical',
                'subject' => 'Πρόβλημα σύνδεσης',
                'body' => 'Δεν ανοίγει το ημερολόγιο.',
            ])
            ->assertRedirect();

        $thread = PlatformChatThread::query()->first();
        $this->assertNotNull($thread);
        $this->assertSame($club->id, $thread->club_id);
        $this->assertDatabaseHas('platform_chat_messages', [
            'thread_id' => $thread->id,
            'user_id' => $admin->id,
            'body' => 'Δεν ανοίγει το ημερολόγιο.',
        ]);

        $this->actingAs($platform)
            ->get(route('platform.chat.show', $thread->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Platform/Chat')
                ->where('thread.subject', 'Πρόβλημα σύνδεσης')
                ->has('thread.messages', 1));

        $this->actingAs($platform)
            ->post(route('platform.chat.reply', $thread->id), [
                'body' => 'Το κοιτάμε τώρα.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('platform_chat_messages', [
            'thread_id' => $thread->id,
            'user_id' => $platform->id,
            'body' => 'Το κοιτάμε τώρα.',
        ]);
    }

    public function test_secretariat_can_reply_in_the_club_thread(): void
    {
        [$club, $admin] = $this->clubUser(Roles::ADMIN);
        [, $secretariat] = $this->clubUser(Roles::SECRETARIAT, $club);

        $this->actingAs($admin)
            ->post(route('admin.support-chat.store'), [
                'topic' => 'accounts',
                'subject' => 'Νέος χρήστης',
                'body' => 'Χρειαζόμαστε λογαριασμό γραμματείας.',
            ])
            ->assertRedirect();

        $thread = PlatformChatThread::query()->firstOrFail();

        $this->actingAs($secretariat)
            ->post(route('admin.support-chat.reply', $thread->id), [
                'body' => 'Συμπληρώνω τα στοιχεία.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('platform_chat_messages', [
            'thread_id' => $thread->id,
            'user_id' => $secretariat->id,
            'body' => 'Συμπληρώνω τα στοιχεία.',
        ]);
    }

    public function test_coach_cannot_open_the_support_chat(): void
    {
        [, $coach] = $this->clubUser(Roles::COACH);

        $this->actingAs($coach)
            ->get(route('admin.support-chat.index'))
            ->assertForbidden();
    }

    public function test_parent_cannot_open_the_support_chat(): void
    {
        [, $parent] = $this->clubUser(Roles::PARENT);

        $this->actingAs($parent)
            ->get(route('admin.support-chat.index'))
            ->assertRedirect();
    }

    public function test_club_admin_cannot_open_another_clubs_thread(): void
    {
        [, $admin] = $this->clubUser(Roles::ADMIN);
        [$otherClub] = $this->clubUser(Roles::ADMIN);
        $thread = PlatformChatThread::query()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $otherClub->id,
            'topic' => 'other',
            'subject' => 'Άλλο θέμα',
            'status' => 'open',
            'last_message_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.support-chat.show', $thread->id))
            ->assertNotFound();
    }

    public function test_club_admin_cannot_open_the_platform_chat_inbox(): void
    {
        [, $admin] = $this->clubUser(Roles::ADMIN);

        $this->actingAs($admin)
            ->get(route('platform.chat.index'))
            ->assertForbidden();
    }

    public function test_platform_admin_can_delete_a_club_conversation(): void
    {
        [, $admin] = $this->clubUser(Roles::ADMIN);
        $platform = $this->platformAdmin();

        $this->actingAs($admin)
            ->post(route('admin.support-chat.store'), [
                'topic' => 'other',
                'subject' => 'Προσωρινό θέμα',
                'body' => 'Αυτό το μήνυμα θα διαγραφεί.',
            ])
            ->assertRedirect();

        $thread = PlatformChatThread::query()->firstOrFail();

        $this->actingAs($platform)
            ->delete(route('platform.chat.destroy', $thread->id))
            ->assertRedirect(route('platform.chat.index'));

        $this->assertDatabaseMissing('platform_chat_threads', ['id' => $thread->id]);
        $this->assertDatabaseMissing('platform_chat_messages', ['thread_id' => $thread->id]);
        $this->assertDatabaseMissing('platform_chat_reads', ['thread_id' => $thread->id]);
    }

    public function test_club_admin_cannot_delete_a_platform_conversation(): void
    {
        [, $admin] = $this->clubUser(Roles::ADMIN);

        $this->actingAs($admin)
            ->post(route('admin.support-chat.store'), [
                'topic' => 'technical',
                'subject' => 'Θέμα συλλόγου',
                'body' => 'Μήνυμα που πρέπει να μείνει.',
            ])
            ->assertRedirect();

        $thread = PlatformChatThread::query()->firstOrFail();

        $this->actingAs($admin)
            ->delete(route('platform.chat.destroy', $thread->id))
            ->assertForbidden();

        $this->assertDatabaseHas('platform_chat_threads', ['id' => $thread->id]);
        $this->assertDatabaseHas('platform_chat_messages', [
            'thread_id' => $thread->id,
            'body' => 'Μήνυμα που πρέπει να μείνει.',
        ]);
    }

    /**
     * @return array{0: Club, 1: User}
     */
    private function clubUser(string $role, ?Club $club = null): array
    {
        $club ??= Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Chat Club '.Str::random(4),
            'slug' => 'chat-'.Str::random(6),
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, [
            'role' => $role,
            'permissions' => json_encode([]),
            'finance_own_entries_only' => false,
            'is_active' => true,
        ]);

        return [$club, $user];
    }

    private function platformAdmin(): User
    {
        return User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_admin' => true,
            'active_club_id' => null,
        ]);
    }
}
