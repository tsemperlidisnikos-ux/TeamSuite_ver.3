<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Facility;
use App\Models\RentalBooking;
use App\Models\RentalSetting;
use App\Models\ScheduleSlot;
use App\Models\Training;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CourtConflictTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{club: Club, user: User, facility: Facility, otherFacility: Facility}
     */
    private function seedClub(): array
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Conflict Club',
            'slug' => 'conflict-'.Str::random(4),
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, [
            'role' => 'admin',
            'permissions' => json_encode([]),
            'finance_own_entries_only' => false,
            'is_active' => true,
        ]);

        $facility = Facility::query()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ',
            'is_rentable' => true,
        ]);
        $otherFacility = Facility::query()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => 'ΠΡΟΠΟΝΗΤΗΡΙΟ 1',
            'is_rentable' => true,
        ]);

        RentalSetting::query()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'public_enabled' => true,
            'rules' => [
                'rules' => [[
                    'facilityId' => $facility->id,
                    'enabled' => true,
                    'slotMinutes' => 60,
                    'windows' => [[
                        'days' => [0, 1, 2, 3, 4, 5, 6],
                        'startTime' => '18:00',
                        'endTime' => '22:00',
                    ]],
                    'hourlyRate' => 80,
                    'hourlyRateFull' => 80,
                    'hourlyRateHalf' => 50,
                ]],
                'notes' => '',
                'heroImageUrl' => null,
            ],
        ]);

        return compact('club', 'user', 'facility', 'otherFacility');
    }

    public function test_calendar_lists_overlap_and_suggests_the_free_court(): void
    {
        $this->travelTo('2026-12-29 10:00:00');
        ['user' => $user, 'club' => $club, 'facility' => $facility] = $this->seedClub();

        Training::query()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'title' => 'Προπόνηση',
            'starts_at' => '2026-12-30 18:00:00',
            'ends_at' => '2026-12-30 19:30:00',
            'status' => 'scheduled',
            'meta' => ['location' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ', 'class_name' => 'ΚΟΡΑΣΙΔΕΣ'],
        ]);
        RentalBooking::query()->create([
            'club_id' => $club->id,
            'facility_id' => $facility->id,
            'customer_name' => 'ΠΕΛΑΤΗΣ ΔΟΚΙΜΗΣ',
            'starts_at' => '2026-12-30 18:00:00',
            'ends_at' => '2026-12-30 19:00:00',
            'status' => 'confirmed',
        ]);

        $this->actingAs($user)
            ->get(route('admin.calendar.index', ['month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Calendar/Index')
                ->has('courtConflicts', 1)
                ->where('courtConflicts.0.facility_name', 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ')
                ->where('courtConflicts.0.training_label', 'Προπόνηση · ΚΟΡΑΣΙΔΕΣ')
                ->where('courtConflicts.0.suggestions.0', 'Ελεύθερο γήπεδο: ΠΡΟΠΟΝΗΤΗΡΙΟ 1 18:00–19:00')
            );
    }

    public function test_rental_booking_is_rejected_when_it_overlaps_a_training(): void
    {
        $this->travelTo('2026-12-29 10:00:00');
        ['user' => $user, 'club' => $club, 'facility' => $facility] = $this->seedClub();

        Training::query()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'facility_id' => $facility->id,
            'title' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ',
            'starts_at' => '2026-12-30 18:00:00',
            'ends_at' => '2026-12-30 19:30:00',
            'status' => 'scheduled',
        ]);

        $this->actingAs($user)
            ->from(route('admin.rentals.index'))
            ->post(route('admin.rentals.book'), [
                'facility_id' => $facility->id,
                'date' => '2026-12-30',
                'start_time' => '18:00',
                'end_time' => '19:00',
                'court_share' => 'full',
                'customer_last_name' => 'ΝΙΚΟΣ',
                'customer_first_name' => 'ΤΕΣΤ',
                'amount' => 80,
            ])
            ->assertRedirect(route('admin.rentals.index'))
            ->assertSessionHasErrors('facility_id');

        $this->assertSame(0, RentalBooking::query()->count());
        $this->assertStringContainsString(
            'Ελεύθερο γήπεδο: ΠΡΟΠΟΝΗΤΗΡΙΟ 1 18:00–19:00',
            session('errors')->first('facility_id'),
        );
    }

    public function test_training_store_is_rejected_when_it_overlaps_a_rental(): void
    {
        $this->travelTo('2026-12-29 10:00:00');
        ['user' => $user, 'club' => $club, 'facility' => $facility] = $this->seedClub();

        RentalBooking::query()->create([
            'club_id' => $club->id,
            'facility_id' => $facility->id,
            'customer_name' => 'ΠΕΛΑΤΗΣ ΔΟΚΙΜΗΣ',
            'starts_at' => '2026-12-30 18:00:00',
            'ends_at' => '2026-12-30 19:00:00',
            'status' => 'pending',
        ]);

        $this->actingAs($user)
            ->from(route('admin.trainings.index'))
            ->post(route('admin.trainings.store'), [
                'date' => '2026-12-30',
                'start_time' => '18:00',
                'end_time' => '19:30',
                'facility_id' => $facility->id,
                'location' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ',
            ])
            ->assertRedirect(route('admin.trainings.index'))
            ->assertSessionHasErrors('facility_id');

        $this->assertSame(0, Training::query()->count());
        $this->assertStringContainsString(
            'Σύγκρουση γηπέδου',
            session('errors')->first('facility_id'),
        );
    }

    public function test_booking_succeeds_when_the_court_is_free_after_the_training(): void
    {
        $this->travelTo('2026-12-29 10:00:00');
        ['user' => $user, 'club' => $club, 'facility' => $facility] = $this->seedClub();

        Training::query()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'facility_id' => $facility->id,
            'title' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ',
            'starts_at' => '2026-12-30 18:00:00',
            'ends_at' => '2026-12-30 19:00:00',
            'status' => 'scheduled',
        ]);

        $this->actingAs($user)
            ->post(route('admin.rentals.book'), [
                'facility_id' => $facility->id,
                'date' => '2026-12-30',
                'start_time' => '19:00',
                'end_time' => '20:00',
                'court_share' => 'full',
                'customer_last_name' => 'ΝΙΚΟΣ',
                'customer_first_name' => 'ΤΕΣΤ',
                'amount' => 80,
            ])
            ->assertRedirect(route('admin.rentals.index', ['tab' => 'bookings']));

        $this->assertSame(1, RentalBooking::query()->count());
        $this->assertSame('19:00', RentalBooking::query()->first()?->starts_at?->format('H:i'));
    }

    public function test_cancelled_rental_does_not_block_a_training(): void
    {
        $this->travelTo('2026-12-29 10:00:00');
        ['user' => $user, 'club' => $club, 'facility' => $facility] = $this->seedClub();

        RentalBooking::query()->create([
            'club_id' => $club->id,
            'facility_id' => $facility->id,
            'customer_name' => 'ΑΚΥΡΩΜΕΝΗ',
            'starts_at' => '2026-12-30 18:00:00',
            'ends_at' => '2026-12-30 19:00:00',
            'status' => 'cancelled',
        ]);

        $this->actingAs($user)
            ->post(route('admin.trainings.store'), [
                'date' => '2026-12-30',
                'start_time' => '18:00',
                'end_time' => '19:30',
                'facility_id' => $facility->id,
                'location' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ',
            ])
            ->assertRedirect(route('admin.trainings.index'));

        $this->assertSame(1, Training::query()->count());
    }

    public function test_other_club_training_does_not_block_a_booking(): void
    {
        $this->travelTo('2026-12-29 10:00:00');
        ['user' => $user, 'facility' => $facility] = $this->seedClub();

        $otherClub = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Other Club',
            'slug' => 'other-'.Str::random(4),
            'is_active' => true,
        ]);
        Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $otherClub->id,
            'title' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ',
            'starts_at' => '2026-12-30 18:00:00',
            'ends_at' => '2026-12-30 19:30:00',
            'status' => 'scheduled',
            'meta' => ['location' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ'],
        ]);

        $this->actingAs($user)
            ->post(route('admin.rentals.book'), [
                'facility_id' => $facility->id,
                'date' => '2026-12-30',
                'start_time' => '18:00',
                'end_time' => '19:00',
                'court_share' => 'full',
                'customer_last_name' => 'ΝΙΚΟΣ',
                'customer_first_name' => 'ΤΕΣΤ',
                'amount' => 80,
            ])
            ->assertRedirect(route('admin.rentals.index', ['tab' => 'bookings']));

        $this->assertSame(1, RentalBooking::query()->where('facility_id', $facility->id)->count());
    }

    public function test_schedule_slot_blocks_a_rental_on_the_same_weekday(): void
    {
        $this->travelTo('2026-12-29 10:00:00');
        ['user' => $user, 'club' => $club, 'facility' => $facility] = $this->seedClub();

        ScheduleSlot::query()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'facility_id' => $facility->id,
            'weekday' => 3,
            'starts_at' => '18:00',
            'ends_at' => '19:30',
            'title' => 'ΚΟΡΑΣΙΔΕΣ',
        ]);

        $this->actingAs($user)
            ->from(route('admin.rentals.index'))
            ->post(route('admin.rentals.book'), [
                'facility_id' => $facility->id,
                'date' => '2026-12-30',
                'start_time' => '18:00',
                'end_time' => '19:00',
                'court_share' => 'half',
                'customer_last_name' => 'ΝΙΚΟΣ',
                'customer_first_name' => 'ΤΕΣΤ',
                'amount' => 50,
            ])
            ->assertSessionHasErrors('facility_id');

        $this->assertSame(0, RentalBooking::query()->count());
    }

    public function test_public_rent_rejects_a_slot_taken_by_a_training(): void
    {
        $this->travelTo('2026-12-29 10:00:00');
        ['club' => $club, 'facility' => $facility] = $this->seedClub();

        Training::query()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'facility_id' => $facility->id,
            'title' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ',
            'starts_at' => '2026-12-30 18:00:00',
            'ends_at' => '2026-12-30 19:30:00',
            'status' => 'scheduled',
        ]);

        $this->from(route('public.rent.show', $club->slug))
            ->post(route('public.rent.store', $club->slug), [
                'facility_id' => $facility->id,
                'customer_last_name' => 'ΝΙΚΟΣ',
                'customer_first_name' => 'ΤΕΣΤ',
                'starts_at' => '2026-12-30 18:00:00',
                'ends_at' => '2026-12-30 19:00:00',
                'court_share' => 'full',
                'amount' => 80,
            ])
            ->assertRedirect(route('public.rent.show', $club->slug))
            ->assertSessionHasErrors([
                'facility_id' => 'Η ώρα δεν είναι διαθέσιμη για αυτό το γήπεδο.',
            ]);

        $this->assertSame(0, RentalBooking::query()->count());
    }

    public function test_family_calendar_hides_court_conflicts(): void
    {
        $this->travelTo('2026-12-29 10:00:00');
        ['club' => $club, 'facility' => $facility] = $this->seedClub();

        $parent = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $parent->clubs()->attach($club->id, [
            'role' => Roles::PARENT,
            'permissions' => json_encode(['calendar']),
            'finance_own_entries_only' => false,
            'is_active' => true,
        ]);

        Training::query()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'facility_id' => $facility->id,
            'title' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ',
            'starts_at' => '2026-12-30 18:00:00',
            'ends_at' => '2026-12-30 19:30:00',
            'status' => 'scheduled',
        ]);
        RentalBooking::query()->create([
            'club_id' => $club->id,
            'facility_id' => $facility->id,
            'customer_name' => 'ΜΥΣΤΙΚΟΣ ΠΕΛΑΤΗΣ',
            'starts_at' => '2026-12-30 18:00:00',
            'ends_at' => '2026-12-30 19:00:00',
            'status' => 'confirmed',
        ]);

        $this->actingAs($parent)
            ->get(route('admin.calendar.index', ['month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Calendar/Index')
                ->where('canManage', false)
                ->has('courtConflicts', 0)
            );
    }

    public function test_dashboard_lists_an_upcoming_court_conflict(): void
    {
        $this->travelTo('2026-12-29 10:00:00');
        ['user' => $user, 'club' => $club, 'facility' => $facility] = $this->seedClub();

        Training::query()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'facility_id' => $facility->id,
            'title' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ',
            'starts_at' => '2026-12-30 18:00:00',
            'ends_at' => '2026-12-30 19:30:00',
            'status' => 'scheduled',
        ]);
        RentalBooking::query()->create([
            'club_id' => $club->id,
            'facility_id' => $facility->id,
            'customer_name' => 'ΠΕΛΑΤΗΣ ΔΟΚΙΜΗΣ',
            'starts_at' => '2026-12-30 18:30:00',
            'ends_at' => '2026-12-30 19:30:00',
            'status' => 'confirmed',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Dashboard')
                ->has('courtConflicts', 1)
                ->where('courtConflicts.0.facility_name', 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ')
            );
    }
}
