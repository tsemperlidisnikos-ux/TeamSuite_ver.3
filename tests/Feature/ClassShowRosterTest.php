<?php

namespace Tests\Feature;

use App\Models\AcademyClass;
use App\Models\Athlete;
use App\Models\AthleteTransaction;
use App\Models\Attendance;
use App\Models\Club;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClassShowRosterTest extends TestCase
{
    use RefreshDatabase;

    public function test_class_profile_shows_registration_number_and_roster_details_from_athlete_meta(): void
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Roster Club',
            'slug' => 'roster-'.Str::random(6),
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $admin->clubs()->attach($club->id, ['role' => 'admin', 'is_active' => true]);

        $class = AcademyClass::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => 'U12',
            'sport' => 'Μπάσκετ',
        ]);

        $athlete = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Νίκος',
            'last_name' => 'Παπαδόπουλος',
            'status' => 'active',
            'phone' => '6900000000',
            'health_card' => true,
            'birth_date' => '2014-05-01',
            'meta' => [
                'registration_number' => 'REG-100',
                'uniform_size' => 'M',
                'jersey_number' => '7',
            ],
        ]);
        $class->athletes()->attach($athlete->id, ['is_primary' => true]);

        AthleteTransaction::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'athlete_id' => $athlete->id,
            'type' => 'charge',
            'amount' => 40,
            'month' => 12,
            'year' => 2026,
        ]);

        Attendance::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'athlete_id' => $athlete->id,
            'status' => 'present',
            'attended_on' => '2026-12-21',
            'meta' => ['class_id' => $class->id],
        ]);

        $this->actingAs($admin)
            ->get(route('admin.classes.show', $class->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Classes/Show')
                ->has('athletes', 1)
                ->where('athletes.0.registration_number', 'REG-100')
                ->where('athletes.0.uniform_size', 'M')
                ->where('athletes.0.jersey_number', '7')
                ->where('athletes.0.health_card', true)
                ->where('athletes.0.fees_current', false)
                ->where('athletes.0.attendance_present', 1)
                ->where('athletes.0.attendance_total', 1)
            );
    }
}
