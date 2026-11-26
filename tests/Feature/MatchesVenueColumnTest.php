<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\SportMatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MatchesVenueColumnTest extends TestCase
{
    use RefreshDatabase;

    public function test_matches_index_shows_venue_column_instead_of_score(): void
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Matches Club',
            'slug' => 'matches-'.Str::random(4),
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, [
            'role' => 'admin',
            'permissions' => json_encode(['matches']),
            'finance_own_entries_only' => false,
            'is_active' => true,
        ]);

        SportMatch::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'starts_at' => '2027-04-19 20:00:00',
            'opponent' => 'ΝΕΟΙ ΓΛΑΥΚΟΥ 2017',
            'venue' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ',
            'home_away' => 'home',
            'status' => 'scheduled',
            'score_for' => null,
            'score_against' => null,
        ]);

        $this->actingAs($user)
            ->get(route('admin.matches.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Matches/Index')
                ->where('columns', function ($columns) {
                    $keys = collect($columns)->pluck('key')->all();
                    $labels = collect($columns)->pluck('label')->all();

                    return in_array('venue', $keys, true)
                        && in_array('Γήπεδο / Χώρος', $labels, true)
                        && ! in_array('score', $keys, true)
                        && ! in_array('Σκορ', $labels, true);
                })
                ->where('items.data.0.venue', 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ')
            );
    }
}
