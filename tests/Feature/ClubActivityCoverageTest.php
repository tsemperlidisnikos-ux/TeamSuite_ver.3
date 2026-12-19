<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Club;
use App\Models\ClubActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ClubActivityCoverageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /**
     * @return array{club: Club, admin: User, athlete: Athlete}
     */
    private function seedClub(): array
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Coverage Club',
            'slug' => 'coverage-'.Str::random(4),
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $admin->clubs()->attach($club->id, ['role' => 'admin', 'is_active' => true]);

        $athlete = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Νίκος',
            'last_name' => 'Γεωργίου',
            'status' => 'active',
            'amka_encrypted' => '12345678901',
        ]);

        return compact('club', 'admin', 'athlete');
    }

    public function test_opening_athlete_list_records_a_read_without_amka(): void
    {
        ['club' => $club, 'admin' => $admin] = $this->seedClub();

        $this->actingAs($admin)
            ->get(route('admin.athletes.index'))
            ->assertOk();

        $log = ClubActivityLog::query()
            ->where('club_id', $club->id)
            ->where('action', 'admin.athletes.index')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('read', $log->meta['kind'] ?? null);
        $this->assertStringContainsString('λίστα αθλητών', $log->description);
        $this->assertStringNotContainsString('12345678901', $log->description);
        $this->assertStringNotContainsString('12345678901', json_encode($log->meta));
    }

    public function test_opening_activity_log_does_not_record_a_read(): void
    {
        ['club' => $club, 'admin' => $admin] = $this->seedClub();

        $this->actingAs($admin)
            ->get(route('admin.activity.index'))
            ->assertOk();

        $this->assertSame(0, ClubActivityLog::query()->where('club_id', $club->id)->count());
    }

    public function test_profile_update_records_an_action_when_no_detailed_log_exists(): void
    {
        ['club' => $club, 'admin' => $admin] = $this->seedClub();

        $this->actingAs($admin)
            ->patch(route('profile.update'), [
                'name' => 'Νέο Όνομα',
                'email' => $admin->email,
            ])
            ->assertRedirect();

        $log = ClubActivityLog::query()
            ->where('club_id', $club->id)
            ->where('action', 'profile.update')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('change', $log->meta['kind'] ?? null);
        $this->assertStringContainsString('προφίλ', $log->summary);
    }

    public function test_athlete_update_keeps_the_detailed_log_without_a_second_generic_entry(): void
    {
        ['club' => $club, 'admin' => $admin, 'athlete' => $athlete] = $this->seedClub();

        $this->actingAs($admin)
            ->patch(route('admin.athletes.update', $athlete->id), [
                'first_name' => 'Νίκος',
                'last_name' => 'Γεωργίου',
                'status' => 'active',
                'phone' => '6900000000',
            ])
            ->assertRedirect();

        $this->assertSame(1, ClubActivityLog::query()
            ->where('club_id', $club->id)
            ->where('action', 'athlete.update')
            ->count());
        $this->assertSame(0, ClubActivityLog::query()
            ->where('club_id', $club->id)
            ->where('action', 'admin.athletes.update')
            ->count());
    }

    public function test_screen_tab_click_records_a_read_and_rejects_guest_and_invalid_payload(): void
    {
        ['club' => $club, 'admin' => $admin] = $this->seedClub();

        $this->postJson(route('activity.client'), [
            'page' => 'καρτέλα τμήματος',
            'label' => 'Αθλητές',
        ])->assertUnauthorized();

        $this->actingAs($admin)
            ->postJson(route('activity.client'), [
                'page' => 'καρτέλα τμήματος',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('label');

        $this->actingAs($admin)
            ->postJson(route('activity.client'), [
                'page' => 'καρτέλα τμήματος',
                'label' => 'Αθλητές',
            ])
            ->assertNoContent();

        $log = ClubActivityLog::query()
            ->where('club_id', $club->id)
            ->where('action', 'ui.view')
            ->first();

        $this->assertNotNull($log);
        $this->assertStringContainsString('Αθλητές', $log->description);
        $this->assertSame('read', $log->meta['kind'] ?? null);
    }
}
