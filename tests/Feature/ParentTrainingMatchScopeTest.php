<?php

namespace Tests\Feature;

use App\Models\AcademyClass;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\ParentAthleteLink;
use App\Models\SportMatch;
use App\Models\Training;
use App\Models\User;
use App\Support\ClubHome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ParentTrainingMatchScopeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{
     *     club: Club,
     *     parentUser: User,
     *     childClass: AcademyClass,
     *     otherClass: AcademyClass,
     *     ownTraining: Training,
     *     otherTraining: Training,
     *     ownMatch: SportMatch,
     *     otherMatch: SportMatch,
     *     clubMatch: SportMatch
     * }
     */
    private function seedParentScope(): array
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Parent Scope Club',
            'slug' => 'parent-scope-'.Str::random(6),
            'is_active' => true,
        ]);

        $parentUser = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $parentUser->clubs()->attach($club->id, [
            'role' => 'parent',
            'is_active' => true,
            'permissions' => json_encode(['trainings', 'matches', 'settings']),
        ]);

        $child = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Νίκος',
            'last_name' => 'Παιδί',
            'status' => 'active',
        ]);
        $otherChild = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Άλλος',
            'last_name' => 'Αθλητής',
            'status' => 'active',
        ]);

        $childClass = AcademyClass::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => 'Παιδί U12',
            'sport' => 'Μπάσκετ',
        ]);
        $otherClass = AcademyClass::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => 'Άλλο U14',
            'sport' => 'Βόλεϊ',
        ]);

        $child->classes()->attach($childClass->id, ['is_primary' => true]);
        $otherChild->classes()->attach($otherClass->id, ['is_primary' => true]);

        ParentAthleteLink::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'parent_user_id' => $parentUser->id,
            'athlete_id' => $child->id,
            'relation' => 'parent',
        ]);

        $ownTraining = Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'academy_class_id' => $childClass->id,
            'title' => 'Προπόνηση παιδιού',
            'starts_at' => now()->addDay()->setTime(18, 0),
            'ends_at' => now()->addDay()->setTime(19, 30),
            'status' => 'scheduled',
        ]);
        $otherTraining = Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'academy_class_id' => $otherClass->id,
            'title' => 'Προπόνηση άλλου τμήματος',
            'starts_at' => now()->addDays(2)->setTime(18, 0),
            'ends_at' => now()->addDays(2)->setTime(19, 30),
            'status' => 'scheduled',
        ]);

        $ownMatch = SportMatch::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'academy_class_id' => $childClass->id,
            'opponent' => 'Αντίπαλος παιδιού',
            'starts_at' => now()->addDays(3)->setTime(18, 0),
            'status' => 'scheduled',
        ]);
        $otherMatch = SportMatch::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'academy_class_id' => $otherClass->id,
            'opponent' => 'Αντίπαλος άλλου',
            'starts_at' => now()->addDays(4)->setTime(18, 0),
            'status' => 'scheduled',
        ]);
        $clubMatch = SportMatch::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'academy_class_id' => null,
            'opponent' => 'Αγώνας συλλόγου',
            'starts_at' => now()->addDays(5)->setTime(18, 0),
            'status' => 'scheduled',
            'meta' => ['sport' => 'Μπάσκετ'],
        ]);

        return compact(
            'club',
            'parentUser',
            'child',
            'childClass',
            'otherClass',
            'ownTraining',
            'otherTraining',
            'ownMatch',
            'otherMatch',
            'clubMatch',
        );
    }

    public function test_parent_sees_only_linked_child_trainings_and_matches(): void
    {
        [
            'parentUser' => $parentUser,
            'childClass' => $childClass,
            'ownTraining' => $ownTraining,
            'ownMatch' => $ownMatch,
        ] = $this->seedParentScope();

        $this->actingAs($parentUser)
            ->get(route('admin.trainings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Trainings/Index')
                ->where('canManage', false)
                ->has('items.data', 1)
                ->where('items.data.0.id', $ownTraining->id)
                ->has('classes', 1)
                ->where('classes.0.id', $childClass->id)
            );

        $this->actingAs($parentUser)
            ->get(route('admin.matches.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Matches/Index')
                ->where('canManage', false)
                ->has('items.data', 1)
                ->where('items.data.0.id', $ownMatch->id)
                ->has('classes', 1)
                ->where('classes.0.id', $childClass->id)
            );
    }

    public function test_parent_sees_trainings_for_every_linked_child(): void
    {
        $seed = $this->seedParentScope();

        $secondChild = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $seed['club']->id,
            'first_name' => 'Μαρία',
            'last_name' => 'Παιδί',
            'status' => 'active',
        ]);
        $secondChild->classes()->attach($seed['otherClass']->id, ['is_primary' => true]);
        ParentAthleteLink::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $seed['club']->id,
            'parent_user_id' => $seed['parentUser']->id,
            'athlete_id' => $secondChild->id,
            'relation' => 'parent',
        ]);

        $this->actingAs($seed['parentUser'])
            ->get(route('admin.trainings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('items.data', 2)
                ->where('items.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect([
                    $seed['ownTraining']->id,
                    $seed['otherTraining']->id,
                ])->sort()->values()->all())
            );
    }

    public function test_parent_cannot_change_trainings_or_matches(): void
    {
        [
            'parentUser' => $parentUser,
            'childClass' => $childClass,
            'ownTraining' => $ownTraining,
            'otherTraining' => $otherTraining,
            'ownMatch' => $ownMatch,
        ] = $this->seedParentScope();

        $this->actingAs($parentUser)
            ->post(route('admin.trainings.store'), [
                'date' => now()->addWeek()->toDateString(),
                'start_time' => '18:00',
                'academy_class_id' => $childClass->id,
                'location' => 'Γήπεδο',
            ])
            ->assertForbidden();

        $this->actingAs($parentUser)
            ->patch(route('admin.trainings.update', $ownTraining->id), [
                'date' => now()->addWeek()->toDateString(),
                'start_time' => '19:00',
                'academy_class_id' => $childClass->id,
                'location' => 'Αλλαγή',
            ])
            ->assertForbidden();

        $this->actingAs($parentUser)
            ->delete(route('admin.trainings.destroy', $otherTraining->id))
            ->assertForbidden();

        $this->actingAs($parentUser)
            ->post(route('admin.matches.store'), [
                'date' => now()->addWeek()->toDateString(),
                'opponent' => 'Νέος αντίπαλος',
                'academy_class_id' => $childClass->id,
            ])
            ->assertForbidden();

        $this->actingAs($parentUser)
            ->delete(route('admin.matches.destroy', $ownMatch->id))
            ->assertForbidden();

        $this->assertDatabaseHas('trainings', [
            'id' => $ownTraining->id,
            'title' => 'Προπόνηση παιδιού',
        ]);
        $this->assertDatabaseHas('trainings', [
            'id' => $otherTraining->id,
            'title' => 'Προπόνηση άλλου τμήματος',
        ]);
        $this->assertDatabaseHas('matches', [
            'id' => $ownMatch->id,
            'opponent' => 'Αντίπαλος παιδιού',
        ]);
    }

    public function test_parent_without_trainings_permission_cannot_open_trainings(): void
    {
        ['parentUser' => $parentUser, 'club' => $club] = $this->seedParentScope();

        $parentUser->clubs()->updateExistingPivot($club->id, [
            'permissions' => json_encode(['fees', 'announcements', 'settings']),
        ]);

        $parent = $parentUser->fresh();

        $this->actingAs($parent)
            ->get(route('admin.trainings.index'))
            ->assertRedirect(route(ClubHome::routeName($parent)));
    }

    public function test_inactive_linked_child_does_not_expose_class_trainings(): void
    {
        $seed = $this->seedParentScope();
        $seed['child']->forceFill(['status' => 'inactive'])->save();

        $this->actingAs($seed['parentUser'])
            ->get(route('admin.trainings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('items.data', 0)
                ->has('classes', 0)
            );
    }
}
