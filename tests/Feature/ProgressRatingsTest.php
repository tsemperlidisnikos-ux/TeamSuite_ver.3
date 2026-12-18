<?php

namespace Tests\Feature;

use App\Models\AcademyClass;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Coach;
use App\Models\ParentAthleteLink;
use App\Models\ProgressReport;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProgressRatingsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{
     *     club: Club,
     *     coachUser: User,
     *     coach: Coach,
     *     class: AcademyClass,
     *     athlete: Athlete,
     *     parentUser: User,
     *     athleteUser: User
     * }
     */
    private function seedProgressContext(): array
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Progress Club',
            'slug' => 'progress-'.Str::random(6),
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
        ]);

        $coach = Coach::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'user_id' => $coachUser->id,
            'email' => $coachUser->email,
            'first_name' => 'Νίκος',
            'last_name' => 'Προπονητής',
            'is_active' => true,
        ]);

        $class = AcademyClass::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'coach_id' => $coach->id,
            'name' => 'U12',
            'sport' => 'Μπάσκετ',
        ]);

        $athlete = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Άννα',
            'last_name' => 'Νικολάου',
            'status' => 'active',
            'email' => 'athlete-progress-'.Str::random(6).'@example.com',
            'gdpr_consent' => 'pending',
        ]);
        $class->athletes()->attach($athlete->id, ['is_primary' => true]);

        $parentUser = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $parentUser->clubs()->attach($club->id, [
            'role' => Roles::PARENT,
            'is_active' => true,
        ]);
        ParentAthleteLink::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'parent_user_id' => $parentUser->id,
            'athlete_id' => $athlete->id,
            'relation' => 'parent',
        ]);

        $athleteUser = User::factory()->create([
            'email' => $athlete->email,
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $athleteUser->clubs()->attach($club->id, [
            'role' => Roles::ATHLETE,
            'is_active' => true,
        ]);

        return compact(
            'club',
            'coachUser',
            'coach',
            'class',
            'athlete',
            'parentUser',
            'athleteUser',
        );
    }

    public function test_coach_stores_rich_progress_rating_with_skills(): void
    {
        ['coachUser' => $user, 'athlete' => $athlete, 'coach' => $coach] = $this->seedProgressContext();

        $this->actingAs($user)
            ->from(route('portal.coach'))
            ->post(route('portal.coach.progress.store'), [
                'athlete_id' => $athlete->id,
                'report_date' => now()->toDateString(),
                'title' => 'Αξιολόγηση μήνα',
                'rating' => 4,
                'body' => 'Καλή πρόοδος στην άμυνα.',
                'skills' => [
                    'technique' => 4,
                    'physical' => 3,
                    'tactical' => 5,
                    'attitude' => 4,
                    'effort' => 5,
                ],
                'visible_to_family' => true,
            ])
            ->assertRedirect();

        $report = ProgressReport::query()->withoutGlobalScopes()
            ->where('athlete_id', $athlete->id)
            ->first();

        $this->assertNotNull($report);
        $this->assertSame($coach->id, $report->coach_id);
        $this->assertSame('Καλή πρόοδος στην άμυνα.', $report->body);
        $this->assertSame(4, data_get($report->meta, 'rating'));
        $this->assertSame('Αξιολόγηση μήνα', data_get($report->meta, 'title'));
        $this->assertSame(4, data_get($report->meta, 'skills.technique'));
        $this->assertSame(5, data_get($report->meta, 'skills.effort'));
        $this->assertTrue((bool) data_get($report->meta, 'visible_to_family'));
    }

    public function test_coach_portal_exposes_progress_payload(): void
    {
        ['coachUser' => $user, 'athlete' => $athlete, 'club' => $club, 'coach' => $coach] = $this->seedProgressContext();

        ProgressReport::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'athlete_id' => $athlete->id,
            'coach_id' => $coach->id,
            'report_date' => now()->toDateString(),
            'body' => 'Σημείωση προπονητή',
            'meta' => [
                'rating' => 5,
                'title' => 'Έλεγχος',
                'skills' => ['technique' => 5, 'effort' => 4],
                'author' => 'Προπονητής Νίκος',
                'visible_to_family' => true,
            ],
        ]);

        $this->actingAs($user)
            ->get(route('portal.coach'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portals/CoachHome')
                ->has('progress_reports', 1)
                ->has('progress_skill_labels')
                ->where('progress_latest_by_athlete.'.$athlete->id.'.rating', 5)
            );
    }

    public function test_family_portals_hide_private_progress_reports(): void
    {
        [
            'parentUser' => $parentUser,
            'athleteUser' => $athleteUser,
            'athlete' => $athlete,
            'club' => $club,
            'coach' => $coach,
        ] = $this->seedProgressContext();

        ProgressReport::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'athlete_id' => $athlete->id,
            'coach_id' => $coach->id,
            'report_date' => now()->toDateString(),
            'body' => 'Ορατή αξιολόγηση',
            'meta' => [
                'rating' => 4,
                'title' => 'Δημόσια',
                'skills' => ['attitude' => 4],
                'visible_to_family' => true,
            ],
        ]);

        ProgressReport::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'athlete_id' => $athlete->id,
            'coach_id' => $coach->id,
            'report_date' => now()->subDay()->toDateString(),
            'body' => 'Ιδιωτική σημείωση',
            'meta' => [
                'rating' => 2,
                'title' => 'Ιδιωτική',
                'skills' => ['effort' => 2],
                'visible_to_family' => false,
            ],
        ]);

        $this->actingAs($parentUser)
            ->get(route('portal.parent'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portals/ParentHome')
                ->has('progress_reports', 1)
                ->where('progress_reports.0.title', 'Δημόσια')
                ->where('progress_reports.0.body', 'Ορατή αξιολόγηση')
            );

        $this->actingAs($athleteUser)
            ->get(route('portal.athlete'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portals/AthleteHome')
                ->has('progress_reports', 1)
                ->where('progress_reports.0.title', 'Δημόσια')
            );
    }

    public function test_coach_cannot_rate_athlete_outside_own_classes(): void
    {
        ['coachUser' => $user, 'club' => $club] = $this->seedProgressContext();

        $outsider = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Άλλος',
            'last_name' => 'Αθλητής',
            'status' => 'active',
            'gdpr_consent' => 'pending',
        ]);

        $this->actingAs($user)
            ->post(route('portal.coach.progress.store'), [
                'athlete_id' => $outsider->id,
                'rating' => 3,
                'body' => 'Δεν επιτρέπεται',
            ])
            ->assertNotFound();

        $this->assertSame(
            0,
            ProgressReport::query()->withoutGlobalScopes()->where('athlete_id', $outsider->id)->count()
        );
    }

    public function test_admin_stores_skills_and_derives_rating_average(): void
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Admin Progress Club',
            'slug' => 'admin-progress-'.Str::random(6),
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, ['role' => 'admin', 'is_active' => true]);

        $athlete = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Μαρία',
            'last_name' => 'Ιωάννου',
            'status' => 'active',
            'gdpr_consent' => 'pending',
        ]);

        $this->actingAs($user)
            ->post(route('admin.athletes.progress.store', $athlete->id), [
                'report_date' => now()->toDateString(),
                'title' => 'Δεξιότητες',
                'skills' => [
                    'technique' => 5,
                    'physical' => 3,
                    'tactical' => 4,
                ],
                'visible_to_family' => false,
            ])
            ->assertRedirect();

        $report = ProgressReport::query()->withoutGlobalScopes()
            ->where('athlete_id', $athlete->id)
            ->first();

        $this->assertNotNull($report);
        $this->assertSame(4, data_get($report->meta, 'rating'));
        $this->assertFalse((bool) data_get($report->meta, 'visible_to_family'));
        $this->assertSame(5, data_get($report->meta, 'skills.technique'));
    }

    public function test_parent_cannot_store_coach_progress(): void
    {
        ['parentUser' => $parentUser, 'athlete' => $athlete] = $this->seedProgressContext();

        $this->actingAs($parentUser)
            ->post(route('portal.coach.progress.store'), [
                'athlete_id' => $athlete->id,
                'rating' => 5,
                'body' => 'Μη εξουσιοδοτημένο',
            ])
            ->assertForbidden();
    }
}
