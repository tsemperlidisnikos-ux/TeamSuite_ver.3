<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Club;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AthletesWithoutSportFilterTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{club: Club, user: User}
     */
    private function seedAdminClub(): array
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Sport Filter Club',
            'slug' => 'sport-filter-'.Str::random(6),
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, ['role' => 'admin', 'is_active' => true]);

        return compact('club', 'user');
    }

    public function test_athletes_list_filters_active_athletes_without_sport(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdminClub();

        $withoutSport = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Νέος',
            'last_name' => 'Αθλητής',
            'status' => 'active',
            'sport' => '',
            'gdpr_consent' => 'pending',
        ]);
        Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Νίκος',
            'last_name' => 'Μπασκετ',
            'status' => 'active',
            'sport' => 'Μπάσκετ',
            'gdpr_consent' => 'pending',
        ]);
        Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Παλιός',
            'last_name' => 'Ανενεργός',
            'status' => 'inactive',
            'sport' => '',
            'gdpr_consent' => 'pending',
        ]);

        $this->actingAs($user)
            ->get(route('admin.athletes.index', [
                'status' => 'active',
                'sport' => 'none',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Athletes/Index')
                ->has('rows.data', 1)
                ->where('rows.data.0.id', $withoutSport->id)
                ->where('filters.sport', 'none')
                ->where('filters.status', 'active')
            );
    }

    public function test_athletes_list_hides_soft_deleted_athletes_without_sport(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdminClub();

        $deleted = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Νέος',
            'last_name' => 'Αθλητής',
            'status' => 'active',
            'sport' => '',
            'gdpr_consent' => 'pending',
        ]);
        $deleted->delete();

        $this->actingAs($user)
            ->get(route('admin.athletes.index', [
                'status' => 'active',
                'sport' => 'none',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Athletes/Index')
                ->has('rows.data', 0)
                ->where('filters.sport', 'none')
            );
    }

    public function test_sport_name_filter_still_matches_partial_sport(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdminClub();

        $basket = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Άννα',
            'last_name' => 'Βόλεϊ',
            'status' => 'active',
            'sport' => 'Βόλεϊ',
            'gdpr_consent' => 'pending',
        ]);
        Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Κενό',
            'last_name' => 'Άθλημα',
            'status' => 'active',
            'sport' => '',
            'gdpr_consent' => 'pending',
        ]);

        $this->actingAs($user)
            ->get(route('admin.athletes.index', ['sport' => 'Βόλεϊ']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Athletes/Index')
                ->has('rows.data', 1)
                ->where('rows.data.0.id', $basket->id)
                ->where('filters.sport', 'Βόλεϊ')
            );
    }
}
