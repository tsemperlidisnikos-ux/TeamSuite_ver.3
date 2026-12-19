<?php

namespace Tests\Feature;

use App\Models\AcademyClass;
use App\Models\Athlete;
use App\Models\AthleteTransaction;
use App\Models\Club;
use App\Models\ClubActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClubActivityDetailTest extends TestCase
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
            'name' => 'Detail Club',
            'slug' => 'detail-'.Str::random(4),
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
            'phone' => '6911111111',
            'monthly_fee' => 40,
        ]);

        return compact('club', 'admin', 'athlete');
    }

    private function platformAdmin(Club $club): User
    {
        return User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'is_platform_admin' => true,
            'active_club_id' => $club->id,
        ]);
    }

    public function test_athlete_update_records_greek_before_and_after_without_amka_value(): void
    {
        ['club' => $club, 'admin' => $admin, 'athlete' => $athlete] = $this->seedClub();

        $this->actingAs($admin)
            ->patch(route('admin.athletes.update', $athlete->id), [
                'first_name' => 'Νίκος',
                'last_name' => 'Γεωργίου',
                'phone' => '6922222222',
                'status' => 'inactive',
                'monthly_fee' => 40,
                'amka' => '12345678901',
            ])
            ->assertRedirect();

        $log = ClubActivityLog::query()
            ->where('club_id', $club->id)
            ->where('action', 'athlete.update')
            ->first();

        $this->assertNotNull($log);
        $this->assertStringContainsString('Τηλέφωνο από 6911111111 σε 6922222222', $log->description);
        $this->assertStringContainsString('Κατάσταση από Ενεργός σε Ανενεργός', $log->description);
        $this->assertStringNotContainsString('12345678901', $log->description);
        $this->assertStringNotContainsString('12345678901', json_encode($log->meta));
        $this->assertSame('change', $log->meta['kind'] ?? null);
        $this->assertNotEmpty($log->meta['changes'] ?? []);
    }

    public function test_opening_athlete_health_tab_records_a_read(): void
    {
        ['club' => $club, 'admin' => $admin, 'athlete' => $athlete] = $this->seedClub();

        $this->actingAs($admin)
            ->get(route('admin.athletes.show', ['id' => $athlete->id, 'tab' => 'health']))
            ->assertOk();

        $log = ClubActivityLog::query()
            ->where('club_id', $club->id)
            ->where('action', 'athlete.view')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('read', $log->meta['kind'] ?? null);
        $this->assertStringContainsString('Γεωργίου Νίκος', $log->description);
        $this->assertStringContainsString('Υγεία', $log->description);
    }

    public function test_opening_athlete_identity_tab_records_amka_read_without_the_value(): void
    {
        ['club' => $club, 'admin' => $admin, 'athlete' => $athlete] = $this->seedClub();
        $athlete->forceFill(['amka_encrypted' => '12345678901'])->save();

        $this->actingAs($admin)
            ->get(route('admin.athletes.show', ['id' => $athlete->id, 'tab' => 'identity']))
            ->assertOk();

        $log = ClubActivityLog::query()
            ->where('club_id', $club->id)
            ->where('action', 'athlete.view')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('read', $log->meta['kind'] ?? null);
        $this->assertSame('identity', $log->meta['tab'] ?? null);
        $this->assertStringContainsString('ΑΜΚΑ', $log->description);
        $this->assertStringNotContainsString('12345678901', $log->description);
        $this->assertStringNotContainsString('12345678901', json_encode($log->meta));
    }

    public function test_clicking_athlete_identity_tab_records_amka_read_without_the_value(): void
    {
        ['club' => $club, 'admin' => $admin, 'athlete' => $athlete] = $this->seedClub();
        $athlete->forceFill(['amka_encrypted' => '12345678901'])->save();

        $this->actingAs($admin)
            ->postJson(route('admin.athletes.tab-view', $athlete->id), ['tab' => 'identity'])
            ->assertNoContent();

        $this->actingAs($admin)
            ->postJson(route('admin.athletes.tab-view', $athlete->id), ['tab' => 'identity'])
            ->assertNoContent();

        $logs = ClubActivityLog::query()
            ->where('club_id', $club->id)
            ->where('action', 'athlete.view')
            ->get();

        $this->assertCount(1, $logs);
        $this->assertSame('identity', $logs->first()->meta['tab'] ?? null);
        $this->assertStringContainsString('ΑΜΚΑ', $logs->first()->description);
        $this->assertStringNotContainsString('12345678901', $logs->first()->description);
        $this->assertStringNotContainsString('12345678901', json_encode($logs->first()->meta));
    }

    public function test_clicking_athlete_health_tab_records_a_health_read(): void
    {
        ['club' => $club, 'admin' => $admin, 'athlete' => $athlete] = $this->seedClub();

        $this->actingAs($admin)
            ->from(route('admin.athletes.show', $athlete->id))
            ->postJson(route('admin.athletes.tab-view', $athlete->id), ['tab' => 'health'])
            ->assertNoContent();

        $log = ClubActivityLog::query()
            ->where('club_id', $club->id)
            ->where('action', 'athlete.view')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('health', $log->meta['tab'] ?? null);
        $this->assertStringContainsString('Υγεία', $log->description);
    }

    public function test_athlete_tab_view_rejects_unknown_tab_and_guest_and_other_club(): void
    {
        ['club' => $club, 'admin' => $admin, 'athlete' => $athlete] = $this->seedClub();

        $this->postJson(route('admin.athletes.tab-view', $athlete->id), ['tab' => 'identity'])
            ->assertUnauthorized();

        $this->actingAs($admin)
            ->from(route('admin.athletes.show', $athlete->id))
            ->post(route('admin.athletes.tab-view', $athlete->id), ['tab' => 'fees'])
            ->assertRedirect(route('admin.athletes.show', $athlete->id))
            ->assertSessionHasErrors('tab');

        $otherClub = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Other Club',
            'slug' => 'other-'.Str::random(4),
            'is_active' => true,
        ]);
        $foreign = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $otherClub->id,
            'first_name' => 'Άλλος',
            'last_name' => 'Αθλητής',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.athletes.tab-view', $foreign->id), ['tab' => 'identity'])
            ->assertNotFound();

        $this->assertSame(0, ClubActivityLog::query()
            ->where('action', 'athlete.view')
            ->where('subject_id', $foreign->id)
            ->count());
        $this->assertSame(0, ClubActivityLog::query()
            ->where('club_id', $club->id)
            ->where('action', 'athlete.view')
            ->count());
    }

    public function test_opening_athlete_documents_class_and_finance_records_reads(): void
    {
        ['club' => $club, 'admin' => $admin] = $this->seedClub();

        $class = AcademyClass::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => 'U12 Μπάσκετ',
            'sport' => 'Μπάσκετ',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.athlete-documents.index', ['status' => 'approved']))
            ->assertOk();
        $this->actingAs($admin)
            ->get(route('admin.classes.show', $class->id))
            ->assertOk();
        $this->actingAs($admin)
            ->get(route('admin.finance.index', ['tab' => 'revenues']))
            ->assertOk();

        $documents = ClubActivityLog::query()
            ->where('club_id', $club->id)
            ->where('action', 'document.list.view')
            ->first();
        $classLog = ClubActivityLog::query()
            ->where('club_id', $club->id)
            ->where('action', 'class.view')
            ->first();
        $finance = ClubActivityLog::query()
            ->where('club_id', $club->id)
            ->where('action', 'finance.view')
            ->first();

        $this->assertNotNull($documents);
        $this->assertStringContainsString('εγκεκριμένα', $documents->description);
        $this->assertSame('read', $documents->meta['kind'] ?? null);
        $this->assertNotNull($classLog);
        $this->assertStringContainsString('U12 Μπάσκετ', $classLog->description);
        $this->assertSame($class->id, $classLog->subject_id);
        $this->assertNotNull($finance);
        $this->assertStringContainsString('Έσοδα', $finance->description);
        $this->assertSame('revenues', $finance->meta['tab'] ?? null);
    }

    public function test_coach_cannot_record_a_documents_list_read(): void
    {
        ['club' => $club] = $this->seedClub();
        $coach = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $coach->clubs()->attach($club->id, ['role' => 'coach', 'is_active' => true]);

        $this->actingAs($coach)
            ->get(route('admin.athlete-documents.index'))
            ->assertForbidden();

        $this->assertSame(0, ClubActivityLog::query()
            ->where('club_id', $club->id)
            ->where('action', 'document.list.view')
            ->count());
    }

    public function test_rejected_athlete_update_records_a_failed_action(): void
    {
        ['club' => $club, 'admin' => $admin, 'athlete' => $athlete] = $this->seedClub();

        $this->actingAs($admin)
            ->from(route('admin.athletes.show', $athlete->id))
            ->patch(route('admin.athletes.update', $athlete->id), [
                'first_name' => '',
                'last_name' => 'Γεωργίου',
                'status' => 'active',
            ])
            ->assertRedirect(route('admin.athletes.show', $athlete->id))
            ->assertSessionHasErrors('first_name');

        $log = ClubActivityLog::query()
            ->where('club_id', $club->id)
            ->where('action', 'request.failed')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('failed', $log->meta['kind'] ?? null);
        $this->assertNotSame('', $log->description);
    }

    public function test_change_filter_includes_older_logs_without_kind(): void
    {
        ['club' => $club, 'admin' => $admin] = $this->seedClub();

        ClubActivityLog::query()->create([
            'club_id' => $club->id,
            'user_id' => $admin->id,
            'action' => 'match.updated',
            'summary' => 'Ενημέρωσε αγώνα',
            'description' => 'παλιός αγώνας',
            'meta' => ['actor_role' => 'admin'],
            'occurred_at' => now(),
        ]);

        $this->actingAs($this->platformAdmin($club))
            ->get(route('admin.activity.index', ['kind' => 'change']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('groups.0.items.0.summary', 'Ενημέρωσε αγώνα')
            );
    }

    public function test_activity_page_includes_change_rows(): void
    {
        ['club' => $club, 'admin' => $admin, 'athlete' => $athlete] = $this->seedClub();

        $this->actingAs($admin)
            ->patch(route('admin.athletes.update', $athlete->id), [
                'first_name' => 'Νίκος',
                'last_name' => 'Γεωργίου',
                'phone' => '6933333333',
                'status' => 'active',
                'monthly_fee' => 40,
            ])
            ->assertRedirect();

        $this->actingAs($this->platformAdmin($club))
            ->get(route('admin.activity.index', ['kind' => 'change']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Activity/Index')
                ->has('groups.0.items.0.changes')
                ->where('filters.kind', 'change')
            );
    }

    public function test_transaction_update_uses_greek_field_labels(): void
    {
        ['club' => $club, 'admin' => $admin, 'athlete' => $athlete] = $this->seedClub();

        $this->actingAs($admin);

        $transaction = AthleteTransaction::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'athlete_id' => $athlete->id,
            'type' => 'payment',
            'amount' => 40,
            'month' => 12,
            'year' => 2026,
        ]);

        $transaction->update(['amount' => 50]);

        $log = ClubActivityLog::query()
            ->where('club_id', $club->id)
            ->where('action', 'transaction.updated')
            ->first();

        $this->assertNotNull($log);
        $this->assertStringContainsString('Ποσό από', $log->description);
        $this->assertSame('Ποσό', $log->meta['changes'][0]['label'] ?? null);
    }
}
