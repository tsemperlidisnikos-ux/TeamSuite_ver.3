<?php

namespace Tests\Feature;

use App\Models\AcademyClass;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Facility;
use App\Models\ParentAthleteLink;
use App\Models\Training;
use App\Models\User;
use App\Services\Backup\TeamSuiteBackupParser;
use App\Services\Backup\TeamSuiteBackupRestoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrainingIndexOrderAndLocationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{club: Club, user: User}
     */
    private function seedAdmin(): array
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Training Order Club',
            'slug' => 'training-order-'.Str::random(6),
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, [
            'role' => 'admin',
            'is_active' => true,
        ]);

        return compact('club', 'user');
    }

    public function test_trainings_index_lists_newest_date_first(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdmin();

        Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'title' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ',
            'starts_at' => '2027-03-29 18:30:00',
            'ends_at' => '2027-03-29 20:00:00',
            'status' => 'scheduled',
        ]);
        Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'title' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ',
            'starts_at' => '2027-08-25 18:30:00',
            'ends_at' => '2027-08-25 20:00:00',
            'status' => 'scheduled',
        ]);
        Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'title' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ',
            'starts_at' => '2027-04-19 18:30:00',
            'ends_at' => '2027-04-19 20:00:00',
            'status' => 'scheduled',
        ]);

        $this->actingAs($user)
            ->get(route('admin.trainings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Trainings/Index')
                ->where('items.data.0.date', '2027-08-25')
                ->where('items.data.1.date', '2027-04-19')
                ->where('items.data.2.date', '2027-03-29')
            );
    }

    public function test_legacy_placeholder_is_replaced_with_the_court_name(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdmin();

        $facility = Facility::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => 'ΠΡΟΠΟΝΗΤΗΡΙΟ 2 (δεξιά) - ΒΟΛΕΪ',
        ]);

        $withCourt = Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'title' => 'Legacy trn_court001',
            'starts_at' => '2027-08-25 18:30:00',
            'status' => 'scheduled',
            'legacy_id' => 'trn_court001',
            'meta' => ['location' => 'ΠΡΟΠΟΝΗΤΗΡΙΟ 1 (αριστερά) - ΚΑΛΟΓΕΡΟΠΟΥΛΟΣ'],
        ]);
        $withFacility = Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'facility_id' => $facility->id,
            'title' => 'Legacy trn_court002',
            'starts_at' => '2027-08-18 18:30:00',
            'status' => 'scheduled',
            'legacy_id' => 'trn_court002',
        ]);
        $withoutCourt = Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'title' => 'Legacy trn_court003',
            'starts_at' => '2027-08-11 18:30:00',
            'status' => 'scheduled',
            'legacy_id' => 'trn_court003',
        ]);

        $this->actingAs($user)
            ->get(route('admin.trainings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('items.data.0.id', $withCourt->id)
                ->where('items.data.0.location', 'ΠΡΟΠΟΝΗΤΗΡΙΟ 1 (αριστερά) - ΚΑΛΟΓΕΡΟΠΟΥΛΟΣ')
                ->where('items.data.1.id', $withFacility->id)
                ->where('items.data.1.location', 'ΠΡΟΠΟΝΗΤΗΡΙΟ 2 (δεξιά) - ΒΟΛΕΪ')
                ->where('items.data.2.id', $withoutCourt->id)
                ->where('items.data.2.location', '—')
            );

        $this->assertDatabaseHas('trainings', [
            'id' => $withCourt->id,
            'title' => 'ΠΡΟΠΟΝΗΤΗΡΙΟ 1 (αριστερά) - ΚΑΛΟΓΕΡΟΠΟΥΛΟΣ',
        ]);
        $this->assertDatabaseHas('trainings', [
            'id' => $withoutCourt->id,
            'title' => null,
        ]);
    }

    public function test_restore_keeps_an_empty_court_instead_of_a_legacy_code(): void
    {
        $payload = [
            'exportedAt' => '2026-12-19T17:44:00',
            'scope' => 'club',
            'sourceClubId' => 'club-legacy-court',
            'clubs' => [[
                'id' => 'club-legacy-court',
                'name' => 'Court Club',
                'slug' => 'court-club',
            ]],
            'appData' => [
                'classes' => [[
                    'id' => 'class_court',
                    'name' => 'ΑΓΩΝΙΣΤΙΚΟ Κ16',
                    'sport' => 'Βόλεϊ',
                ]],
                'trainings' => [[
                    'id' => 'trn_emptycourt',
                    'date' => '2027-03-29',
                    'startTime' => '18:30',
                    'endTime' => '20:00',
                    'location' => '',
                    'notes' => '',
                    'classId' => 'class_court',
                ]],
            ],
        ];

        $parsed = app(TeamSuiteBackupParser::class)->parse(json_encode($payload, JSON_THROW_ON_ERROR));
        app(TeamSuiteBackupRestoreService::class)->restoreClub($parsed, 'merge');

        $training = Training::query()->withoutGlobalScopes()
            ->where('legacy_id', 'trn_emptycourt')
            ->first();

        $this->assertNotNull($training);
        $this->assertNull($training->title);
        $this->assertSame('—', Training::locationLabel($training->title, is_array($training->meta) ? $training->meta : []));
    }

    public function test_parent_sees_child_trainings_newest_first_without_legacy_court_codes(): void
    {
        ['club' => $club] = $this->seedAdmin();

        $parent = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $parent->clubs()->attach($club->id, [
            'role' => 'parent',
            'is_active' => true,
            'permissions' => json_encode(['trainings', 'matches', 'settings']),
        ]);

        $childClass = AcademyClass::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => 'ΑΓΩΝΙΣΤΙΚΟ Κ16 Α\'',
            'sport' => 'Βόλεϊ',
        ]);
        $otherClass = AcademyClass::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => 'Άλλο τμήμα',
            'sport' => 'Μπάσκετ',
        ]);
        $child = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Παιδί',
            'last_name' => 'Γονέα',
            'status' => 'active',
        ]);
        $child->classes()->attach($childClass->id, ['is_primary' => true]);
        ParentAthleteLink::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'parent_user_id' => $parent->id,
            'athlete_id' => $child->id,
            'relation' => 'parent',
        ]);

        Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'academy_class_id' => $childClass->id,
            'title' => 'Legacy trn_parentold',
            'starts_at' => '2027-03-29 18:30:00',
            'ends_at' => '2027-03-29 20:00:00',
            'status' => 'scheduled',
        ]);
        Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'academy_class_id' => $childClass->id,
            'title' => 'Legacy trn_parentnew',
            'starts_at' => '2027-08-25 18:30:00',
            'ends_at' => '2027-08-25 20:00:00',
            'status' => 'scheduled',
        ]);
        Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'academy_class_id' => $otherClass->id,
            'title' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ',
            'starts_at' => '2027-09-01 18:30:00',
            'ends_at' => '2027-09-01 20:00:00',
            'status' => 'scheduled',
        ]);

        $this->actingAs($parent)
            ->get(route('admin.trainings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Trainings/Index')
                ->where('canManage', false)
                ->has('items.data', 2)
                ->where('items.data.0.date', '2027-08-25')
                ->where('items.data.0.location', '—')
                ->where('items.data.1.date', '2027-03-29')
                ->where('items.data.1.location', '—')
            );
    }
}
