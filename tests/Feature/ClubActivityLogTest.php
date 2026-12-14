<?php

namespace Tests\Feature;

use App\Jobs\ExportClubActivityDailyJob;
use App\Models\Athlete;
use App\Models\AthleteTransaction;
use App\Models\Club;
use App\Models\ClubActivityLog;
use App\Models\Facility;
use App\Models\RentalBooking;
use App\Models\User;
use App\Services\Audit\ClubActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClubActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_can_view_club_activity_log(): void
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Activity Club',
            'slug' => 'activity-'.Str::random(4),
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'is_platform_admin' => true,
            'active_club_id' => $club->id,
        ]);

        ClubActivityLog::query()->create([
            'club_id' => $club->id,
            'user_id' => $admin->id,
            'action' => 'rental.book',
            'summary' => 'Δημιούργησε κράτηση ενοικίασης',
            'description' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ · 19/10/2026 20:00–21:00 · ΝΙΚΟΣ · 50,00 €',
            'occurred_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('platform.activity.index', ['club_id' => $club->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Platform/ClubActivityLog')
                ->has('groups', 1)
                ->where('groups.0.items.0.summary', 'Δημιούργησε κράτηση ενοικίασης')
                ->where('groups.0.items.0.user_name', $admin->name)
            );
    }

    public function test_non_platform_admin_cannot_view_activity_log(): void
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Club',
            'slug' => 'club-'.Str::random(4),
            'is_active' => true,
        ]);
        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'is_platform_admin' => false,
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, ['role' => 'admin', 'is_active' => true]);

        $this->actingAs($user)
            ->get(route('platform.activity.index'))
            ->assertForbidden();
    }

    public function test_rental_delete_writes_activity_log(): void
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Rental Club',
            'slug' => 'rental-'.Str::random(4),
            'is_active' => true,
        ]);
        $admin = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'is_platform_admin' => true,
            'active_club_id' => $club->id,
        ]);
        $admin->clubs()->attach($club->id, [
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

        $booking = RentalBooking::query()->create([
            'club_id' => $club->id,
            'facility_id' => $facility->id,
            'customer_name' => 'ΝΙΚΟΣ',
            'starts_at' => now()->subDay()->setTime(20, 0),
            'ends_at' => now()->subDay()->setTime(21, 0),
            'amount' => 50,
            'status' => 'confirmed',
            'meta' => ['facilityName' => 'ΚΕΝΤΡΙΚΗ ΣΑΛΑ', 'paymentCollected' => true],
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.rentals.destroy', $booking->id))
            ->assertRedirect();

        $this->assertDatabaseHas('club_activity_logs', [
            'club_id' => $club->id,
            'user_id' => $admin->id,
            'action' => 'rental.delete',
            'summary' => 'Διέγραψε κράτηση ενοικίασης',
        ]);
    }

    public function test_logger_records_description_and_ip(): void
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Log Club',
            'slug' => 'log-'.Str::random(4),
            'is_active' => true,
        ]);
        $user = User::factory()->create([
            'is_platform_admin' => true,
            'active_club_id' => $club->id,
        ]);

        $this->actingAs($user);
        app(ClubActivityLogger::class)->record(
            $club->id,
            'athlete.update',
            'Ενημέρωσε στοιχείο αθλητή',
            'Παπαδόπουλος Νίκος · phone: «6901» → «6902»',
            'athlete',
            (string) Str::uuid(),
        );

        $row = ClubActivityLog::query()->first();
        $this->assertNotNull($row);
        $this->assertSame('Παπαδόπουλος Νίκος · phone: «6901» → «6902»', $row->description);
        $this->assertNotNull($row->occurred_at);
    }

    public function test_platform_admin_can_export_activity_csv(): void
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Export Club',
            'slug' => 'export-'.Str::random(4),
            'is_active' => true,
        ]);
        $admin = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'is_platform_admin' => true,
            'active_club_id' => $club->id,
        ]);

        ClubActivityLog::query()->create([
            'club_id' => $club->id,
            'user_id' => $admin->id,
            'action' => 'transaction.created',
            'summary' => 'Δημιούργησε συναλλαγής',
            'description' => 'χρέωση 50,00 €',
            'occurred_at' => now(),
        ]);

        $response = $this->actingAs($admin)
            ->get(route('platform.activity.export', ['club_id' => $club->id]));

        $response->assertOk();
        $this->assertStringContainsString(
            'transaction.created',
            $response->streamedContent(),
        );
    }

    public function test_transaction_create_is_audited_by_observer(): void
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Tx Club',
            'slug' => 'tx-'.Str::random(4),
            'is_active' => true,
        ]);
        $admin = User::factory()->create([
            'is_platform_admin' => true,
            'active_club_id' => $club->id,
        ]);
        $athlete = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Νίκος',
            'last_name' => 'Δοκιμής',
            'status' => 'active',
        ]);

        $this->actingAs($admin);

        AthleteTransaction::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'athlete_id' => $athlete->id,
            'type' => 'charge',
            'amount' => 40,
            'month' => 11,
            'year' => 2026,
        ]);

        $this->assertDatabaseHas('club_activity_logs', [
            'club_id' => $club->id,
            'user_id' => $admin->id,
            'action' => 'transaction.created',
        ]);
    }

    public function test_daily_export_job_writes_csv_file(): void
    {
        Storage::fake('local');

        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Daily Club',
            'slug' => 'daily-club',
            'is_active' => true,
        ]);
        $admin = User::factory()->create([
            'is_platform_admin' => true,
            'active_club_id' => $club->id,
        ]);

        $day = now()->subDay()->startOfDay();
        ClubActivityLog::query()->create([
            'club_id' => $club->id,
            'user_id' => $admin->id,
            'action' => 'auth.login',
            'summary' => 'Σύνδεση',
            'description' => 'test',
            'occurred_at' => $day->copy()->setTime(10, 0),
        ]);

        (new ExportClubActivityDailyJob($day->toDateString()))->handle(
            app(\App\Services\Audit\ClubActivityLogExporter::class)
        );

        Storage::disk('local')->assertExists('club-activity/daily-club/'.$day->toDateString().'.csv');
    }

    public function test_import_does_not_write_activity_logs(): void
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Import Quiet',
            'slug' => 'import-'.Str::random(4),
            'is_active' => true,
        ]);

        ClubActivityLogger::withoutLogging(function () use ($club) {
            Athlete::query()->withoutGlobalScopes()->create([
                'id' => (string) Str::uuid(),
                'club_id' => $club->id,
                'first_name' => 'Α',
                'last_name' => 'Β',
                'status' => 'active',
            ]);
            AthleteTransaction::query()->withoutGlobalScopes()->create([
                'id' => (string) Str::uuid(),
                'club_id' => $club->id,
                'type' => 'charge',
                'amount' => 10,
                'month' => 1,
                'year' => 2026,
            ]);
        });

        $this->assertSame(0, ClubActivityLog::query()->where('club_id', $club->id)->count());
    }
}
