<?php

namespace Tests\Feature;

use App\Models\AcademyClass;
use App\Models\Announcement;
use App\Models\Athlete;
use App\Models\AthleteTransaction;
use App\Models\Club;
use App\Models\Facility;
use App\Models\GalleryPhoto;
use App\Models\ParentAthleteLink;
use App\Models\RentalBooking;
use App\Models\ScheduleSlot;
use App\Models\Training;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FamilyRolePermissionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{
     *     club: Club,
     *     parentUser: User,
     *     athleteUser: User,
     *     child: Athlete,
     *     other: Athlete,
     *     ownClass: AcademyClass,
     *     otherClass: AcademyClass
     * }
     */
    private function seedFamily(array $parentPermissions, array $athletePermissions): array
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Family Permission Club',
            'slug' => 'family-perm-'.Str::random(6),
            'is_active' => true,
        ]);

        $parentUser = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $parentUser->clubs()->attach($club->id, [
            'role' => Roles::PARENT,
            'is_active' => true,
            'permissions' => json_encode($parentPermissions),
        ]);

        $athleteEmail = 'athlete-'.Str::random(6).'@example.com';
        $athleteUser = User::factory()->create([
            'email' => $athleteEmail,
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $athleteUser->clubs()->attach($club->id, [
            'role' => Roles::ATHLETE,
            'is_active' => true,
            'permissions' => json_encode($athletePermissions),
        ]);

        $ownClass = AcademyClass::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => 'U12',
            'sport' => 'Ποδόσφαιρο',
        ]);
        $otherClass = AcademyClass::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => 'U14',
            'sport' => 'Ποδόσφαιρο',
        ]);

        $child = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Νίκος',
            'last_name' => 'Παιδί',
            'email' => $athleteEmail,
            'status' => 'active',
            'gdpr_consent' => 'pending',
        ]);
        $other = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Άλλος',
            'last_name' => 'Αθλητής',
            'status' => 'active',
            'gdpr_consent' => 'pending',
        ]);
        $ownClass->athletes()->attach($child->id, ['is_primary' => true]);
        $otherClass->athletes()->attach($other->id, ['is_primary' => true]);

        ParentAthleteLink::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'parent_user_id' => $parentUser->id,
            'athlete_id' => $child->id,
            'relation' => 'parent',
        ]);

        return compact(
            'club',
            'parentUser',
            'athleteUser',
            'child',
            'other',
            'ownClass',
            'otherClass',
        );
    }

    public function test_parent_portal_hides_sections_that_the_role_does_not_allow(): void
    {
        ['parentUser' => $user] = $this->seedFamily(
            ['settings'],
            ['schedule'],
        );

        $this->actingAs($user)
            ->get(route('portal.parent', ['tab' => 'payments']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portals/ParentHome')
                ->where('tab', 'overview')
                ->where('permissions', ['settings'])
                ->has('balances', 0)
                ->has('trainings', 0)
                ->has('matches', 0)
                ->has('recent_attendance', 0)
                ->has('announcements', 0)
                ->has('documents')
                ->has('progress_reports')
            );
    }

    public function test_parent_without_attendance_cannot_submit_absence(): void
    {
        ['parentUser' => $user, 'child' => $child] = $this->seedFamily(
            ['fees', 'settings'],
            ['schedule'],
        );

        $this->actingAs($user)
            ->post(route('portal.parent.absence'), [
                'athlete_id' => $child->id,
                'date' => now()->toDateString(),
                'reason' => 'sick',
            ])
            ->assertForbidden();
    }

    public function test_parent_without_fees_cannot_start_checkout(): void
    {
        ['parentUser' => $user, 'child' => $child] = $this->seedFamily(
            ['announcements', 'settings'],
            ['schedule'],
        );

        $this->actingAs($user)
            ->postJson(route('portal.parent.checkout'), [
                'athlete_id' => $child->id,
                'provider' => 'viva',
            ])
            ->assertForbidden();
    }

    public function test_parent_cannot_open_the_athlete_portal(): void
    {
        ['parentUser' => $user] = $this->seedFamily(
            ['fees', 'announcements', 'settings'],
            ['schedule'],
        );

        $this->actingAs($user)
            ->get(route('portal.athlete'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portals/WrongApp')
                ->where('audience', 'athlete')
            );
    }

    public function test_athlete_portal_hides_sections_that_the_role_does_not_allow(): void
    {
        ['athleteUser' => $user] = $this->seedFamily(
            ['fees', 'settings'],
            ['settings'],
        );

        $this->actingAs($user)
            ->get(route('portal.athlete'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portals/AthleteHome')
                ->where('permissions', ['settings'])
                ->where('balance', null)
                ->where('attendanceStats', null)
                ->has('trainings', 0)
                ->has('announcements', 0)
                ->has('progress_reports')
            );
    }

    public function test_parent_with_rental_sees_no_customer_bookings_and_cannot_book(): void
    {
        ['parentUser' => $user, 'club' => $club] = $this->seedFamily(
            ['rental', 'settings'],
            ['schedule'],
        );

        $facility = Facility::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => 'Γήπεδο Α',
            'is_rentable' => true,
        ]);

        RentalBooking::query()->create([
            'club_id' => $club->id,
            'facility_id' => $facility->id,
            'customer_name' => 'Πελάτης Κράτησης',
            'customer_email' => 'rental-secret@example.com',
            'customer_phone' => '6900000099',
            'starts_at' => now()->addDay()->setTime(20, 0),
            'ends_at' => now()->addDay()->setTime(21, 0),
            'amount' => 40,
            'status' => 'confirmed',
            'meta' => ['paymentCollected' => false],
        ]);

        $response = $this->actingAs($user)
            ->get(route('admin.rentals.index'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Rentals/Index')
                ->where('familyReadOnly', true)
                ->has('upcomingBookings', 0)
                ->has('pastBookings', 0)
                ->has('uncollected', 0)
                ->has('items.data', 0)
            );
        $response->assertDontSee('rental-secret@example.com');
        $response->assertDontSee('6900000099');
        $response->assertDontSee('Πελάτης Κράτησης');

        $this->actingAs($user)
            ->post(route('admin.rentals.book'), [
                'facility_id' => $facility->id,
            ])
            ->assertForbidden();
    }

    public function test_family_cannot_create_partner_businesses(): void
    {
        ['parentUser' => $parent, 'athleteUser' => $athlete] = $this->seedFamily(
            ['partnerBusinesses', 'settings'],
            ['partnerBusinesses', 'settings'],
        );

        $this->actingAs($parent)
            ->get(route('admin.partners.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Partners/Index')
                ->where('familyReadOnly', true)
            );

        $this->actingAs($parent)
            ->post(route('admin.partners.store'), ['name' => 'Νέος συνεργάτης'])
            ->assertForbidden();

        $this->actingAs($athlete)
            ->post(route('admin.partners.store'), ['name' => 'Νέος συνεργάτης'])
            ->assertForbidden();

        $this->assertDatabaseMissing('partner_businesses', [
            'name' => 'Νέος συνεργάτης',
        ]);
    }

    public function test_athlete_fees_show_only_self_and_bulk_charge_is_forbidden(): void
    {
        ['athleteUser' => $user, 'child' => $child] = $this->seedFamily(
            ['fees', 'settings'],
            ['fees', 'settings'],
        );

        $this->actingAs($user)
            ->get(route('admin.fees.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Fees/Index')
                ->where('parentReadOnly', true)
                ->has('rows', 1)
                ->where('rows.0.id', $child->id)
            );

        $this->actingAs($user)
            ->post(route('admin.fees.bulk-charge'), [
                'athlete_ids' => [$child->id],
                'amount' => 10,
            ])
            ->assertForbidden();
    }

    public function test_athlete_attendance_shows_only_self_and_marking_is_forbidden(): void
    {
        ['athleteUser' => $user, 'child' => $child, 'ownClass' => $ownClass] = $this->seedFamily(
            ['fees', 'settings'],
            ['attendance', 'settings'],
        );

        $this->actingAs($user)
            ->get(route('admin.attendance.index', ['class_id' => $ownClass->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Attendance/Index')
                ->where('familyReadOnly', true)
                ->has('athletes', 1)
                ->where('athletes.0.id', $child->id)
            );

        $this->actingAs($user)
            ->post(route('admin.attendance.upsert'), [
                'class_id' => $ownClass->id,
                'date' => now()->toDateString(),
                'athlete_id' => $child->id,
                'status' => 'present',
            ])
            ->assertForbidden();
    }

    public function test_athlete_schedule_shows_only_own_classes_and_writes_are_forbidden(): void
    {
        [
            'club' => $club,
            'athleteUser' => $user,
            'ownClass' => $ownClass,
            'otherClass' => $otherClass,
        ] = $this->seedFamily(
            ['fees', 'settings'],
            ['schedule', 'settings'],
        );

        $ownSlot = ScheduleSlot::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'academy_class_id' => $ownClass->id,
            'weekday' => 1,
            'starts_at' => '18:00',
            'ends_at' => '19:00',
            'title' => 'Δικό τμήμα',
        ]);
        ScheduleSlot::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'academy_class_id' => $otherClass->id,
            'weekday' => 2,
            'starts_at' => '18:00',
            'ends_at' => '19:00',
            'title' => 'Άλλο τμήμα',
        ]);

        $this->actingAs($user)
            ->get(route('admin.schedule.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Schedule/Index')
                ->where('familyReadOnly', true)
                ->has('slots', 1)
                ->where('slots.0.id', $ownSlot->id)
            );

        $this->actingAs($user)
            ->post(route('admin.schedule.store'), [
                'academy_class_id' => $ownClass->id,
                'weekday' => 3,
                'starts_at' => '18:00',
                'ends_at' => '19:00',
            ])
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('admin.schedule.generate-trainings'), [
                'from' => now()->toDateString(),
                'days' => 7,
            ])
            ->assertForbidden();
    }

    public function test_athlete_announcements_are_read_only_and_filtered(): void
    {
        ['club' => $club, 'athleteUser' => $user] = $this->seedFamily(
            ['fees', 'settings'],
            ['announcements', 'settings'],
        );

        Announcement::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'created_by' => $user->id,
            'title' => 'Για αθλητές',
            'body' => 'Ορατή',
            'audience' => ['roles' => ['athlete']],
            'published_at' => now(),
            'meta' => [],
        ]);
        Announcement::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'created_by' => $user->id,
            'title' => 'Μόνο για γονείς',
            'body' => 'Κρυφή',
            'audience' => ['roles' => ['parent']],
            'published_at' => now(),
            'meta' => [],
        ]);

        $this->actingAs($user)
            ->get(route('admin.announcements.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Announcements/Index')
                ->where('parentReadOnly', true)
                ->has('items.data', 1)
                ->where('items.data.0.title', 'Για αθλητές')
            );

        $this->actingAs($user)
            ->post(route('admin.announcements.store'), [
                'title' => 'Νέα από αθλητή',
                'body' => 'Δεν πρέπει να αποθηκευτεί.',
                'roles' => ['athlete'],
                'class_ids' => [],
                'publish' => true,
                'send_email' => false,
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('announcements', [
            'title' => 'Νέα από αθλητή',
        ]);
    }

    public function test_parent_without_announcements_cannot_open_announcements(): void
    {
        ['club' => $club, 'parentUser' => $user] = $this->seedFamily(
            ['fees', 'settings'],
            ['schedule'],
        );

        Announcement::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'created_by' => $user->id,
            'title' => 'Κρυφή ανακοίνωση',
            'body' => 'Χωρίς δικαίωμα',
            'audience' => ['roles' => ['parent']],
            'published_at' => now(),
            'meta' => [],
        ]);

        $this->actingAs($user)
            ->get(route('portal.parent'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portals/ParentHome')
                ->has('announcements', 0)
            );

        $this->actingAs($user)
            ->get(route('admin.announcements.index'))
            ->assertRedirect();
    }

    public function test_athlete_with_trainings_sees_only_own_class_sessions(): void
    {
        [
            'club' => $club,
            'athleteUser' => $user,
            'ownClass' => $ownClass,
            'otherClass' => $otherClass,
        ] = $this->seedFamily(
            ['fees', 'settings'],
            ['trainings', 'settings'],
        );

        $ownTraining = Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'academy_class_id' => $ownClass->id,
            'title' => 'Προπόνηση δικού τμήματος',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
            'status' => 'scheduled',
        ]);
        Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'academy_class_id' => $otherClass->id,
            'title' => 'Προπόνηση άλλου τμήματος',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
            'status' => 'scheduled',
        ]);

        $this->actingAs($user)
            ->get(route('admin.trainings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Trainings/Index')
                ->where('canManage', false)
                ->has('items.data', 1)
                ->where('items.data.0.id', $ownTraining->id)
            );

        $this->actingAs($user)
            ->post(route('admin.trainings.store'), [
                'title' => 'Νέα προπόνηση',
                'academy_class_id' => $ownClass->id,
            ])
            ->assertForbidden();
    }

    public function test_family_dashboard_redirects_to_the_portal(): void
    {
        ['parentUser' => $parent, 'athleteUser' => $athlete] = $this->seedFamily(
            ['dashboard', 'settings'],
            ['dashboard', 'settings'],
        );

        $this->actingAs($parent)
            ->get(route('dashboard'))
            ->assertRedirect(route('portal.parent'));

        $this->actingAs($athlete)
            ->get(route('dashboard'))
            ->assertRedirect(route('portal.athlete'));
    }

    public function test_family_settings_show_only_the_password_tab(): void
    {
        ['parentUser' => $user, 'club' => $club] = $this->seedFamily(
            ['settings'],
            ['settings'],
        );

        $this->actingAs($user)
            ->get(route('admin.settings.index', ['tab' => 'email']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Settings/Index')
                ->where('tab', 'password')
                ->where('familyPasswordOnly', true)
                ->where('settings', [])
                ->where('users', [])
                ->where('gdprAthletes', [])
            );

        $this->actingAs($user)
            ->post(route('admin.settings.club.update'), [
                'name' => 'Αλλαγμένο όνομα',
            ])
            ->assertForbidden();

        $this->assertSame('Family Permission Club', $club->fresh()->name);
    }

    public function test_family_athletes_are_limited_to_linked_records(): void
    {
        [
            'parentUser' => $parent,
            'athleteUser' => $athleteUser,
            'child' => $child,
            'other' => $other,
        ] = $this->seedFamily(
            ['athletes', 'settings'],
            ['athletes', 'settings'],
        );

        $this->actingAs($parent)
            ->get(route('admin.athletes.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Athletes/Index')
                ->has('rows.data', 1)
                ->where('rows.data.0.id', $child->id)
                ->where('capabilities.canCreate', false)
                ->has('pendingApplications', 0)
            );

        $this->actingAs($parent)
            ->get(route('admin.athletes.show', $other->id))
            ->assertNotFound();

        $this->actingAs($athleteUser)
            ->get(route('admin.athletes.show', $child->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', false)
                ->where('athlete.id', $child->id)
            );
    }

    public function test_family_class_roster_hides_other_athletes(): void
    {
        [
            'parentUser' => $user,
            'child' => $child,
            'other' => $other,
            'ownClass' => $ownClass,
            'otherClass' => $otherClass,
        ] = $this->seedFamily(
            ['classes', 'settings'],
            ['classes', 'settings'],
        );

        $ownClass->athletes()->attach($other->id, ['is_primary' => false]);

        $this->actingAs($user)
            ->get(route('admin.classes.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Classes/Index')
                ->where('canManage', false)
                ->has('items.data', 1)
                ->where('items.data.0.id', $ownClass->id)
            );

        $this->actingAs($user)
            ->get(route('admin.classes.show', $ownClass->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', false)
                ->has('athletes', 1)
                ->where('athletes.0.id', $child->id)
                ->has('availableAthletes', 0)
            );

        $this->actingAs($user)
            ->get(route('admin.classes.show', $otherClass->id))
            ->assertNotFound();
    }

    public function test_family_calendar_hides_rental_customer_names(): void
    {
        ['parentUser' => $user, 'club' => $club] = $this->seedFamily(
            ['calendar', 'settings'],
            ['calendar', 'settings'],
        );

        $facility = Facility::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => 'Γήπεδο Α',
            'is_rentable' => true,
        ]);
        $starts = now()->startOfMonth()->addDays(3)->setTime(18, 0);
        RentalBooking::query()->create([
            'club_id' => $club->id,
            'facility_id' => $facility->id,
            'customer_name' => 'Μυστικός Πελάτης',
            'starts_at' => $starts,
            'ends_at' => $starts->copy()->addHour(),
            'status' => 'confirmed',
        ]);

        $day = $starts->format('Y-m-d');

        $this->actingAs($user)
            ->get(route('admin.calendar.index', [
                'month' => $starts->month,
                'year' => $starts->year,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Calendar/Index')
                ->where('events.'.$day.'.0.label', 'Ενοικίαση')
            );
    }

    public function test_family_cannot_open_finance_or_prints(): void
    {
        ['parentUser' => $user] = $this->seedFamily(
            ['finance', 'prints', 'settings'],
            ['finance', 'prints', 'settings'],
        );

        $this->actingAs($user)
            ->get(route('admin.finance.index'))
            ->assertRedirect(route('portal.parent'));

        $this->actingAs($user)
            ->get(route('admin.prints.index'))
            ->assertRedirect(route('portal.parent'));
    }

    public function test_family_transactions_and_photos_stay_read_only_and_scoped(): void
    {
        [
            'parentUser' => $user,
            'club' => $club,
            'child' => $child,
            'other' => $other,
        ] = $this->seedFamily(
            ['transactions', 'photos', 'settings'],
            ['transactions', 'photos', 'settings'],
        );

        AthleteTransaction::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'athlete_id' => $other->id,
            'type' => 'charge',
            'amount' => 40,
            'month' => (int) now()->month,
            'year' => (int) now()->year,
        ]);
        GalleryPhoto::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'title' => 'Ομαδική',
            'path' => 'gallery/demo.jpg',
            'gdpr_cleared' => true,
            'meta' => [],
        ]);

        $this->actingAs($user)
            ->get(route('admin.transactions.index', ['athlete_id' => $other->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Transactions/Index')
                ->where('canManage', false)
                ->has('athletes', 1)
                ->where('athletes.0.id', $child->id)
                ->where('athletes.0.amka', '')
                ->where('selected', null)
            );

        $this->actingAs($user)
            ->post(route('admin.transactions.store'), [
                'athlete_id' => $child->id,
                'type' => 'payment',
                'amount' => 10,
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('athlete_transactions', [
            'athlete_id' => $child->id,
            'type' => 'payment',
            'amount' => 10,
        ]);

        $this->actingAs($user)
            ->get(route('admin.photos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Photos/Index')
                ->where('canManage', false)
                ->has('consentAthletes', 0)
            );

        $this->actingAs($user)
            ->post(route('admin.photos.store'), [
                'title' => 'Νέα φωτογραφία',
                'path' => 'gallery/new.jpg',
            ])
            ->assertForbidden();
    }
}
