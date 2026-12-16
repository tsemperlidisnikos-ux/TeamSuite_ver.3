<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubActivityLog;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClubActivityAdminAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /**
     * @return array{club: Club, admin: User, secretariat: User, coach: User}
     */
    private function seedClub(): array
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Activity Club',
            'slug' => 'act-'.Str::random(5),
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $admin->clubs()->attach($club->id, [
            'role' => Roles::ADMIN,
            'is_active' => true,
            'permissions' => json_encode(['settings', 'dashboard']),
        ]);

        $secretariat = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $secretariat->clubs()->attach($club->id, [
            'role' => Roles::SECRETARIAT,
            'is_active' => true,
            'permissions' => json_encode(['settings', 'dashboard', 'finance']),
        ]);

        $coach = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $coach->clubs()->attach($club->id, [
            'role' => Roles::COACH,
            'is_active' => true,
            'permissions' => json_encode(['dashboard', 'athletes', 'announcements']),
        ]);

        ClubActivityLog::query()->create([
            'club_id' => $club->id,
            'user_id' => $admin->id,
            'action' => 'expense.created',
            'summary' => 'Δημιούργησε εξόδου',
            'description' => '50,00 € · ΠΑΡΑΒΟΛΑ · δοκιμή',
            'occurred_at' => now(),
        ]);

        return compact('club', 'admin', 'secretariat', 'coach');
    }

    public function test_club_admin_can_view_activity_log(): void
    {
        ['admin' => $admin] = $this->seedClub();

        $this->actingAs($admin)
            ->get(route('admin.activity.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Activity/Index')
                ->has('groups', 1)
                ->where('groups.0.items.0.summary', 'Δημιούργησε εξόδου')
            );
    }

    public function test_secretariat_can_view_activity_log(): void
    {
        ['secretariat' => $secretariat] = $this->seedClub();

        $this->actingAs($secretariat)
            ->get(route('admin.activity.index'))
            ->assertOk();
    }

    public function test_coach_cannot_view_activity_log(): void
    {
        ['coach' => $coach] = $this->seedClub();

        // Without settings module, EnsureClubModule redirects away from the log.
        $this->actingAs($coach)
            ->get(route('admin.activity.index'))
            ->assertRedirect();
    }

    public function test_creating_club_user_writes_activity_log(): void
    {
        ['club' => $club, 'admin' => $admin] = $this->seedClub();

        $this->actingAs($admin)
            ->post(route('admin.settings.users.store'), [
                'name' => 'Νέος Χρήστης',
                'email' => 'new.user@example.com',
                'password' => 'secret12',
                'role' => 'secretariat',
                'permissions' => ['dashboard', 'finance'],
                'is_active' => 1,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('club_activity_logs', [
            'club_id' => $club->id,
            'action' => 'user.create',
            'user_id' => $admin->id,
        ]);
    }
}
