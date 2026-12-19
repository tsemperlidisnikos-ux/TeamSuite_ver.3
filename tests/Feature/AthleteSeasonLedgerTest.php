<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\AthleteTransaction;
use App\Models\Attendance;
use App\Models\Club;
use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AthleteSeasonLedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_athlete_profile_shows_monthly_season_charges_payments_and_attendance(): void
    {
        $this->travelTo('2026-12-19 12:00:00');
        ['user' => $user, 'club' => $club, 'athlete' => $athlete] = $this->seedAdminClub();

        $this->charge($club->id, $athlete->id, 75, 11, 2026);
        $this->charge($club->id, $athlete->id, 35, 11, 2026);
        $this->payment($club->id, $athlete->id, 75, 11, 2026);
        $this->charge($club->id, $athlete->id, 35, 12, 2026);
        $this->charge($club->id, $athlete->id, 40, 7, 2026);

        $this->attendance($club->id, $athlete->id, '2026-11-04', 'present');
        $this->attendance($club->id, $athlete->id, '2026-11-11', 'late');
        $this->attendance($club->id, $athlete->id, '2026-12-02', 'absent');
        $this->attendance($club->id, $athlete->id, '2026-07-15', 'present');

        $this->actingAs($user)
            ->get(route('admin.athletes.show', $athlete->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Athletes/Show')
                ->where('feeSeason.season_start', 2026)
                ->where('feeSeason.season_label', '2026-27')
                ->has('feeSeason.rows', 12)
                ->where('feeSeason.rows.0.label', 'Αύγουστος 2026')
                ->where('feeSeason.rows.3.label', 'Νοέμβριος 2026')
                ->where('feeSeason.rows.3.charge', 110)
                ->where('feeSeason.rows.3.payment', 75)
                ->where('feeSeason.rows.3.balance', 35)
                ->where('feeSeason.rows.3.present', 2)
                ->where('feeSeason.rows.3.absent', 0)
                ->where('feeSeason.rows.4.label', 'Δεκέμβριος 2026')
                ->where('feeSeason.rows.4.charge', 35)
                ->where('feeSeason.rows.4.absent', 1)
                ->where('feeSeason.totals.charge', 145)
                ->where('feeSeason.totals.payment', 75)
                ->where('feeSeason.totals.balance', 70)
                ->where('feeSeason.totals.present', 2)
                ->where('feeSeason.totals.absent', 1)
            );
    }

    public function test_athlete_profile_season_switch_excludes_other_season_rows(): void
    {
        $this->travelTo('2026-12-19 12:00:00');
        ['user' => $user, 'club' => $club, 'athlete' => $athlete] = $this->seedAdminClub();

        $this->charge($club->id, $athlete->id, 40, 7, 2026);
        $this->charge($club->id, $athlete->id, 35, 11, 2026);

        $this->actingAs($user)
            ->get(route('admin.athletes.show', [
                'id' => $athlete->id,
                'season_start' => 2025,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('feeSeason.season_start', 2025)
                ->where('feeSeason.season_label', '2025-26')
                ->where('feeSeason.rows.11.label', 'Ιούλιος 2026')
                ->where('feeSeason.rows.11.charge', 40)
                ->where('feeSeason.totals.charge', 40)
                ->where('feeSeason.totals.payment', 0)
            );
    }

    public function test_invalid_season_falls_back_to_the_current_season(): void
    {
        $this->travelTo('2026-12-19 12:00:00');
        ['user' => $user, 'athlete' => $athlete] = $this->seedAdminClub();

        $this->actingAs($user)
            ->get(route('admin.athletes.show', [
                'id' => $athlete->id,
                'season_start' => 1990,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('feeSeason.season_start', 2026)
                ->where('feeSeason.season_label', '2026-27')
            );
    }

    public function test_athlete_from_another_club_is_not_found(): void
    {
        ['user' => $user] = $this->seedAdminClub();
        $otherClub = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Άλλος Σύλλογος',
            'slug' => 'other-'.Str::random(6),
            'is_active' => true,
        ]);
        $foreign = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $otherClub->id,
            'first_name' => 'Ξένος',
            'last_name' => 'Αθλητής',
            'status' => 'active',
            'gdpr_consent' => 'pending',
        ]);

        $this->actingAs($user)
            ->get(route('admin.athletes.show', $foreign->id))
            ->assertNotFound();
    }

    public function test_guest_is_redirected_from_athlete_profile(): void
    {
        ['athlete' => $athlete] = $this->seedAdminClub();

        $this->get(route('admin.athletes.show', $athlete->id))
            ->assertRedirect(route('login'));
    }

    /**
     * @return array{club: Club, user: User, athlete: Athlete}
     */
    private function seedAdminClub(): array
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Ledger Club',
            'slug' => 'ledger-'.Str::random(6),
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
            'first_name' => 'Αντιγόνη',
            'last_name' => 'Αγγελοπούλου',
            'status' => 'active',
            'monthly_fee' => 35,
            'gdpr_consent' => 'pending',
        ]);

        return compact('club', 'user', 'athlete');
    }

    private function charge(string $clubId, string $athleteId, float $amount, int $month, int $year): void
    {
        AthleteTransaction::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $clubId,
            'athlete_id' => $athleteId,
            'type' => 'charge',
            'amount' => $amount,
            'month' => $month,
            'year' => $year,
        ]);
    }

    private function payment(string $clubId, string $athleteId, float $amount, int $month, int $year): void
    {
        AthleteTransaction::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $clubId,
            'athlete_id' => $athleteId,
            'type' => 'payment',
            'amount' => $amount,
            'month' => $month,
            'year' => $year,
        ]);
    }

    private function attendance(string $clubId, string $athleteId, string $date, string $status): void
    {
        $training = Training::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $clubId,
            'title' => 'Προπόνηση '.$date,
            'starts_at' => $date.' 18:00:00',
        ]);

        Attendance::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $clubId,
            'training_id' => $training->id,
            'athlete_id' => $athleteId,
            'status' => $status,
            'attended_on' => $date,
        ]);
    }
}
