<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\PlatformWaitlist;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class WaitlistApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_approval_creates_club_and_admin_login(): void
    {
        $admin = $this->platformAdmin();
        $row = $this->waitlistRow();

        $response = $this->actingAs($admin)
            ->patch(route('platform.waitlist.update', $row->id), [
                'status' => 'approved',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('provisioned');

        $row->refresh();
        $this->assertSame('approved', $row->status);
        $this->assertNotNull($row->club_id);
        $this->assertNotNull($row->user_id);

        $club = Club::query()->find($row->club_id);
        $this->assertNotNull($club);
        $this->assertSame('Α.Ο. Νίκη', $club->name);
        $this->assertTrue($club->is_active);
        $this->assertDatabaseHas('club_settings', ['club_id' => $club->id]);

        $user = User::query()->find($row->user_id);
        $this->assertNotNull($user);
        $this->assertSame('academy@example.com', $user->email);
        $this->assertSame($club->id, $user->active_club_id);
        $this->assertSame(Roles::ADMIN, $user->roleInClub($club));

        $password = session('provisioned.password');
        $this->assertIsString($password);
        $this->assertTrue(Hash::check($password, $user->password));

        $this->post(route('logout'));
        $this->post(route('login'), [
            'email' => 'academy@example.com',
            'password' => $password,
        ])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_second_approval_does_not_create_a_duplicate_club(): void
    {
        $admin = $this->platformAdmin();
        $row = $this->waitlistRow();

        $this->actingAs($admin)
            ->patch(route('platform.waitlist.update', $row->id), ['status' => 'approved'])
            ->assertRedirect();

        $row->refresh();
        $clubId = $row->club_id;
        $userId = $row->user_id;

        $this->actingAs($admin)
            ->patch(route('platform.waitlist.update', $row->id), ['status' => 'approved'])
            ->assertRedirect();

        $row->refresh();
        $this->assertSame($clubId, $row->club_id);
        $this->assertSame($userId, $row->user_id);
        $this->assertSame(1, Club::query()->where('name', 'Α.Ο. Νίκη')->count());
        $this->assertSame(1, User::query()->where('email', 'academy@example.com')->count());
    }

    public function test_already_approved_application_without_account_can_be_completed(): void
    {
        $admin = $this->platformAdmin();
        $row = $this->waitlistRow(['status' => 'approved']);

        $this->actingAs($admin)
            ->patch(route('platform.waitlist.update', $row->id), ['status' => 'approved'])
            ->assertRedirect();

        $row->refresh();
        $this->assertTrue($row->accountReady());
        $this->assertDatabaseHas('clubs', ['id' => $row->club_id, 'name' => 'Α.Ο. Νίκη']);
        $this->assertDatabaseHas('users', ['id' => $row->user_id, 'email' => 'academy@example.com']);
    }

    public function test_rejection_does_not_create_a_club_account(): void
    {
        $admin = $this->platformAdmin();
        $row = $this->waitlistRow();

        $this->actingAs($admin)
            ->patch(route('platform.waitlist.update', $row->id), ['status' => 'rejected'])
            ->assertRedirect();

        $row->refresh();
        $this->assertSame('rejected', $row->status);
        $this->assertNull($row->club_id);
        $this->assertDatabaseMissing('users', ['email' => 'academy@example.com']);
        $this->assertSame(0, Club::query()->count());
    }

    public function test_club_admin_cannot_approve_waitlist_applications(): void
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Existing Club',
            'slug' => 'existing-'.Str::random(4),
            'is_active' => true,
        ]);
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, [
            'role' => Roles::ADMIN,
            'permissions' => json_encode([]),
            'finance_own_entries_only' => false,
            'is_active' => true,
        ]);
        $row = $this->waitlistRow();

        $this->actingAs($user)
            ->patch(route('platform.waitlist.update', $row->id), ['status' => 'approved'])
            ->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'academy@example.com']);
    }

    public function test_approval_attaches_an_existing_user_without_changing_the_password(): void
    {
        $admin = $this->platformAdmin();
        $existing = User::factory()->create([
            'email' => 'academy@example.com',
            'password' => Hash::make('keep-this-password'),
            'email_verified_at' => now(),
        ]);
        $row = $this->waitlistRow();

        $this->actingAs($admin)
            ->patch(route('platform.waitlist.update', $row->id), ['status' => 'approved'])
            ->assertRedirect()
            ->assertSessionHas('provisioned');

        $this->assertFalse((bool) session('provisioned.created_user'));
        $this->assertNull(session('provisioned.password'));

        $existing->refresh();
        $row->refresh();
        $this->assertSame($existing->id, $row->user_id);
        $this->assertTrue(Hash::check('keep-this-password', $existing->password));
        $this->assertSame(Roles::ADMIN, $existing->roleInClub(Club::query()->find($row->club_id)));
    }

    private function platformAdmin(): User
    {
        return User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_admin' => true,
            'active_club_id' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function waitlistRow(array $overrides = []): PlatformWaitlist
    {
        return PlatformWaitlist::query()->create([
            'id' => (string) Str::uuid(),
            'club_name' => 'Α.Ο. Νίκη',
            'contact_name' => 'Γιάννης Παπαδόπουλος',
            'email' => 'academy@example.com',
            'phone' => '6900000000',
            'status' => 'pending',
            ...$overrides,
        ]);
    }
}
