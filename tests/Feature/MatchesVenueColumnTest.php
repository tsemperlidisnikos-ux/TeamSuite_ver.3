<?php

namespace Tests\Feature;

use App\Models\AcademyClass;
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

    /**
     * @return array{club: Club, user: User}
     */
    private function seedAdmin(): array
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

        return compact('club', 'user');
    }

    public function test_matches_index_shows_venue_column_instead_of_score(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdmin();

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
                ->where('items.data.0.home_away_label', 'Εντός')
            );
    }

    public function test_legacy_vercel_match_meta_is_repaired_on_index(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdmin();

        $class = AcademyClass::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => 'ΑΝΔΡΙΚΟ ΑΠΟΛΛΩΝΙΑΔΑ',
            'sport' => 'Μπάσκετ',
        ]);

        $match = SportMatch::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'academy_class_id' => $class->id,
            'starts_at' => '2026-11-26 23:30:00',
            'opponent' => 'ΝΕΟΙ ΓΛΑΥΚΟΥ 2017',
            'venue' => 'home',
            'home_away' => null,
            'status' => 'scheduled',
            'meta' => [
                'date' => '2027-04-19',
                'time' => '20:00',
                'sport' => 'Μπάσκετ',
                'location' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ',
                'notes' => '',
            ],
        ]);

        $this->actingAs($user)
            ->get(route('admin.matches.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Matches/Index')
                ->where('items.data.0.venue', 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ')
                ->where('items.data.0.home_away_label', 'Εντός')
                ->where('items.data.0.class_name', 'ΑΝΔΡΙΚΟ ΑΠΟΛΛΩΝΙΑΔΑ')
                ->where('items.data.0.date_label', '19 Απρ 2027 - 20:00')
                ->where('items.data.0.opponent_label', "ΝΕΟΙ ΓΛΑΥΚΟΥ 2017\nΜπάσκετ")
            );

        $match->refresh();
        $this->assertSame('home', $match->home_away);
        $this->assertSame('ΚΕΝΤΡΙΚΗ ΣΑΛΑ', $match->venue);
        $this->assertSame('2027-04-19 20:00:00', $match->starts_at?->format('Y-m-d H:i:s'));
    }

    public function test_matches_are_sorted_upcoming_nearest_then_past(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdmin();

        SportMatch::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'starts_at' => now()->addMonths(3),
            'opponent' => 'ΜΑΚΡΙΝΟΣ',
            'venue' => 'ΣΑΛΑ Α',
            'home_away' => 'home',
            'status' => 'scheduled',
        ]);
        SportMatch::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'starts_at' => now()->addDays(2),
            'opponent' => 'ΚΟΝΤΙΝΟΣ',
            'venue' => 'ΣΑΛΑ Β',
            'home_away' => 'away',
            'status' => 'scheduled',
        ]);
        SportMatch::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'starts_at' => now()->subDays(10),
            'opponent' => 'ΠΑΛΙΟΣ',
            'venue' => 'ΣΑΛΑ Γ',
            'home_away' => 'home',
            'status' => 'played',
        ]);
        SportMatch::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'starts_at' => now()->subDays(1),
            'opponent' => 'ΧΘΕΣ',
            'venue' => 'ΣΑΛΑ Δ',
            'home_away' => 'home',
            'status' => 'played',
        ]);

        $this->actingAs($user)
            ->get(route('admin.matches.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Matches/Index')
                ->where('items.data.0.opponent', 'ΚΟΝΤΙΝΟΣ')
                ->where('items.data.1.opponent', 'ΜΑΚΡΙΝΟΣ')
                ->where('items.data.2.opponent', 'ΧΘΕΣ')
                ->where('items.data.3.opponent', 'ΠΑΛΙΟΣ')
            );
    }

    public function test_matches_index_includes_far_future_year_matches(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdmin();

        for ($i = 0; $i < 40; $i++) {
            SportMatch::query()->withoutGlobalScopes()->create([
                'id' => (string) Str::uuid(),
                'club_id' => $club->id,
                'starts_at' => now()->subDays($i + 1),
                'opponent' => 'ΠΑΡΕΛΘΟΝ '.$i,
                'venue' => 'ΣΑΛΑ',
                'home_away' => 'home',
                'status' => 'played',
            ]);
        }

        SportMatch::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'starts_at' => '2027-04-19 20:00:00',
            'opponent' => 'ΝΕΟΙ ΓΛΑΥΚΟΥ 2017',
            'venue' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ',
            'home_away' => 'home',
            'status' => 'scheduled',
        ]);

        $this->actingAs($user)
            ->get(route('admin.matches.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Matches/Index')
                ->where('items.total', 41)
                ->where('items.data', function ($rows) {
                    $opponents = collect($rows)->pluck('opponent')->all();

                    return count($rows) === 41
                        && in_array('ΝΕΟΙ ΓΛΑΥΚΟΥ 2017', $opponents, true)
                        && ($opponents[0] ?? null) === 'ΝΕΟΙ ΓΛΑΥΚΟΥ 2017';
                })
            );
    }
}
