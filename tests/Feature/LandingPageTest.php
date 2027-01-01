<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_sees_the_public_landing_page(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Landing')
                ->has('screenshots', 5)
                ->where('videoUrl', '/promo/teamsuite-promo.mp4')
                ->where('onePagerUrl', '/promo/teamsuite-one-pager.pdf'));
    }

    public function test_guest_can_open_the_one_pager(): void
    {
        $this->get('/one-pager')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/OnePager')
                ->where('onePagerUrl', '/promo/teamsuite-one-pager.pdf'));
    }

    public function test_signed_in_club_admin_is_sent_to_the_club_home(): void
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Landing Club',
            'slug' => 'landing-'.Str::random(6),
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
        ]);

        $this->actingAs($admin)
            ->get('/')
            ->assertRedirect(route('dashboard'));
    }
}
