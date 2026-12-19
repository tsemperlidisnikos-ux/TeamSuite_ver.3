<?php

namespace Tests\Feature;

use App\Models\AcademyClass;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Coach;
use App\Models\Training;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CoachDesktopHomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_coach_sees_sport_classes_and_coach_menu(): void
    {
        $seed = $this->seedCoachSportScope();

        $this->actingAs($seed['coachUser'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/CoachHome')
                ->where('classes_count', 2)
                ->where('athlete_count', 2)
                ->has('navigation.items', 10)
                ->where('navigation.items.0.label', 'Αρχική')
                ->where('navigation.items.3.label', 'Τα Τμήματά μου')
                ->where('navigation.items.7.label', 'Απουσίες / Παρουσίες')
                ->where('navigation.modules', fn ($modules) => collect($modules)->contains('photos')
                    && ! collect($modules)->contains('settings')
                    && ! collect($modules)->contains('staff'))
            );

        $this->actingAs($seed['coachUser'])
            ->get(route('admin.classes.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('items.data', 2)
                ->where('items.data', fn ($rows) => collect($rows)->pluck('name')->sort()->values()->all() === ['U12 Own', 'U14 Same Sport'])
            );

        $this->actingAs($seed['coachUser'])
            ->get(route('admin.trainings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('items.data', 2));

        $this->actingAs($seed['coachUser'])
            ->get(route('admin.classes.show', $seed['otherSportClass']->id))
            ->assertNotFound();

        $this->actingAs($seed['coachUser'])
            ->get(route('admin.settings.index'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_coach_can_save_attendance_for_same_sport_class(): void
    {
        $seed = $this->seedCoachSportScope();
        $date = now()->toDateString();

        $this->actingAs($seed['coachUser'])
            ->from(route('dashboard'))
            ->post(route('portal.coach.attendance'), [
                'class_id' => $seed['sameSportClass']->id,
                'date' => $date,
                'marks' => [
                    ['athlete_id' => $seed['sameSportAthlete']->id, 'status' => 'present'],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('attendances', [
            'athlete_id' => $seed['sameSportAthlete']->id,
            'status' => 'present',
        ]);
    }

    /**
     * @return array{
     *     coachUser: User,
     *     sameSportClass: AcademyClass,
     *     otherSportClass: AcademyClass,
     *     sameSportAthlete: Athlete
     * }
     */
    private function seedCoachSportScope(): array
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Coach Home Club',
            'slug' => 'coach-home-'.Str::random(6),
            'is_active' => true,
        ]);

        $coachUser = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $coachUser->clubs()->attach($club->id, [
            'role' => Roles::COACH,
            'is_active' => true,
            'permissions' => json_encode([]),
        ]);

        $coach = Coach::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'user_id' => $coachUser->id,
            'email' => $coachUser->email,
            'first_name' => 'Ιωάννης',
            'last_name' => 'Προπονητής',
            'sport' => 'Μπάσκετ',
            'is_active' => true,
        ]);

        $otherCoach = Coach::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Άλλος',
            'last_name' => 'Προπονητής',
            'sport' => 'Μπάσκετ',
            'is_active' => true,
        ]);

        $ownClass = AcademyClass::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'coach_id' => $coach->id,
            'name' => 'U12 Own',
            'sport' => 'Μπάσκετ',
        ]);

        $sameSportClass = AcademyClass::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'coach_id' => $otherCoach->id,
            'name' => 'U14 Same Sport',
            'sport' => 'Μπάσκετ',
        ]);

        $otherSportClass = AcademyClass::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'coach_id' => $otherCoach->id,
            'name' => 'Volley',
            'sport' => 'Βόλεϊ',
        ]);

        $ownAthlete = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Άννα',
            'last_name' => 'Δική',
            'status' => 'active',
            'gdpr_consent' => 'pending',
        ]);
        $ownClass->athletes()->attach($ownAthlete->id, ['is_primary' => true]);

        $sameSportAthlete = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Νίκος',
            'last_name' => 'Ίδιο',
            'status' => 'active',
            'gdpr_consent' => 'pending',
        ]);
        $sameSportClass->athletes()->attach($sameSportAthlete->id, ['is_primary' => true]);

        Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'academy_class_id' => $ownClass->id,
            'coach_id' => $coach->id,
            'title' => 'Own training',
            'starts_at' => now()->addDay()->setTime(18, 0),
            'ends_at' => now()->addDay()->setTime(19, 30),
            'status' => 'scheduled',
        ]);

        Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'academy_class_id' => $sameSportClass->id,
            'coach_id' => $otherCoach->id,
            'title' => 'Same sport training',
            'starts_at' => now()->addDays(2)->setTime(18, 0),
            'ends_at' => now()->addDays(2)->setTime(19, 30),
            'status' => 'scheduled',
        ]);

        Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'academy_class_id' => $otherSportClass->id,
            'coach_id' => $otherCoach->id,
            'title' => 'Other sport training',
            'starts_at' => now()->addDays(3)->setTime(18, 0),
            'ends_at' => now()->addDays(3)->setTime(19, 30),
            'status' => 'scheduled',
        ]);

        return compact('coachUser', 'sameSportClass', 'otherSportClass', 'sameSportAthlete');
    }
}
