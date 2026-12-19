<?php

namespace Tests\Feature;

use App\Models\AcademyClass;
use App\Models\Athlete;
use App\Models\AthleteTransaction;
use App\Models\Club;
use App\Models\ClubSeason;
use App\Models\FeeChargeTemplate;
use App\Models\ScheduleSlot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SeasonRolloverTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_preview_and_open_next_season(): void
    {
        $seed = $this->seedSeasonClub();

        $this->actingAs($seed['admin'])
            ->get(route('admin.settings.seasons.rollover', [
                'source_season_id' => $seed['season']->id,
                'include_unassigned_classes' => 0,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Settings/SeasonRollover')
                ->where('preview.class_count', 1)
                ->where('preview.athlete_count', 1)
                ->where('preview.schedule_count', 1)
            );

        $this->actingAs($seed['admin'])
            ->post(route('admin.settings.seasons.rollover.store'), [
                'source_season_id' => $seed['season']->id,
                'include_unassigned_classes' => false,
                'name' => '2027-2028',
                'starts_on' => '2027-09-01',
                'ends_on' => '2028-06-30',
                'copy_classes' => true,
                'copy_rosters' => true,
                'copy_schedule' => true,
                'move_athletes' => true,
                'generate_fees' => true,
                'activate_new_season' => true,
            ])
            ->assertRedirect(route('admin.settings.index', ['tab' => 'seasons']));

        $newSeason = ClubSeason::query()->withoutGlobalScopes()
            ->where('club_id', $seed['club']->id)
            ->where('name', '2027-2028')
            ->first();
        $this->assertNotNull($newSeason);
        $this->assertTrue((bool) $newSeason->is_active);
        $this->assertFalse((bool) $seed['season']->fresh()->is_active);

        $newClass = AcademyClass::query()->withoutGlobalScopes()
            ->where('club_season_id', $newSeason->id)
            ->first();
        $this->assertNotNull($newClass);
        $this->assertSame('U12', $newClass->name);
        $this->assertTrue($newClass->athletes()->where('athletes.id', $seed['athlete']->id)->exists());
        $this->assertFalse($seed['class']->athletes()->where('athletes.id', $seed['athlete']->id)->exists());

        $this->assertSame(1, ScheduleSlot::query()->withoutGlobalScopes()->where('academy_class_id', $newClass->id)->count());
        $this->assertSame(1, ScheduleSlot::query()->withoutGlobalScopes()->where('academy_class_id', $seed['class']->id)->count());

        $template = $seed['template']->fresh();
        $this->assertSame($newClass->id, data_get($template->meta, 'class_id'));

        $this->assertTrue(
            AthleteTransaction::query()->withoutGlobalScopes()
                ->where('athlete_id', $seed['athlete']->id)
                ->where('type', 'charge')
                ->where('year', 2027)
                ->where('month', 9)
                ->exists()
        );
    }

    public function test_duplicate_season_name_is_rejected(): void
    {
        $seed = $this->seedSeasonClub();

        $this->actingAs($seed['admin'])
            ->from(route('admin.settings.seasons.rollover'))
            ->post(route('admin.settings.seasons.rollover.store'), [
                'source_season_id' => $seed['season']->id,
                'name' => '2026-2027',
                'starts_on' => '2027-09-01',
                'copy_classes' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('name');

        $this->assertSame(1, ClubSeason::query()->withoutGlobalScopes()->where('club_id', $seed['club']->id)->count());
    }

    public function test_coach_cannot_open_season_rollover(): void
    {
        $seed = $this->seedSeasonClub();
        $coach = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $seed['club']->id,
        ]);
        $coach->clubs()->attach($seed['club']->id, ['role' => 'coach', 'is_active' => true]);

        $this->actingAs($coach)
            ->get(route('admin.settings.seasons.rollover'))
            ->assertForbidden();
    }

    /**
     * @return array{club: Club, admin: User, season: ClubSeason, class: AcademyClass, athlete: Athlete, template: FeeChargeTemplate}
     */
    private function seedSeasonClub(): array
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Season Club',
            'slug' => 'season-'.Str::random(6),
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $admin->clubs()->attach($club->id, ['role' => 'admin', 'is_active' => true]);

        $season = ClubSeason::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => '2026-2027',
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-06-30',
            'is_active' => true,
        ]);

        $class = AcademyClass::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'club_season_id' => $season->id,
            'name' => 'U12',
            'sport' => 'Μπάσκετ',
            'max_students' => 20,
            'monthly_fee' => 40,
        ]);

        $athlete = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Νίκος',
            'last_name' => 'Αθανασίου',
            'status' => 'active',
        ]);
        $class->athletes()->attach($athlete->id, ['is_primary' => true]);

        ScheduleSlot::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'academy_class_id' => $class->id,
            'weekday' => 2,
            'starts_at' => '17:00',
            'ends_at' => '18:30',
            'title' => 'Προπόνηση',
        ]);

        $template = FeeChargeTemplate::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => 'Μηνιαία U12',
            'amount' => 40,
            'applies_to' => 'class',
            'is_active' => true,
            'meta' => [
                'class_id' => $class->id,
                'months' => [9],
            ],
        ]);

        return compact('club', 'admin', 'season', 'class', 'athlete', 'template');
    }
}
