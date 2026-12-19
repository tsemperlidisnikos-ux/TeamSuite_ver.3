<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\AthleteTransaction;
use App\Models\CashAccount;
use App\Models\ClosedFinanceMonth;
use App\Models\Club;
use App\Models\ClubSetting;
use App\Models\Revenue;
use App\Models\Sport;
use App\Models\User;
use App\Models\WarehouseProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminUiParityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{club: Club, user: User}
     */
    private function seedAdmin(): array
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Parity Club',
            'slug' => 'parity-'.Str::random(5),
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, ['role' => 'admin', 'is_active' => true]);

        return compact('club', 'user');
    }

    public function test_guest_is_redirected_from_warehouse_movement(): void
    {
        $this->post(route('admin.warehouse.movements.store'), [
            'warehouse_product_id' => (string) Str::uuid(),
            'type' => 'in',
            'quantity' => 1,
        ])->assertRedirect(route('login'));
    }

    public function test_schedule_index_exposes_weekly_grid_props(): void
    {
        ['user' => $user] = $this->seedAdmin();

        $this->actingAs($user)
            ->get(route('admin.schedule.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Schedule/Index')
                ->has('slots')
                ->has('weekStart')
                ->has('facilities')
            );
    }

    public function test_trainings_index_keeps_items_and_exposes_form_lookups(): void
    {
        ['user' => $user] = $this->seedAdmin();

        $this->actingAs($user)
            ->get(route('admin.trainings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Trainings/Index')
                ->has('items.data')
                ->has('classes')
                ->has('facilities')
            );
    }

    public function test_warehouse_in_movement_increases_stock(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdmin();
        $product = WarehouseProduct::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => 'Φανέλα',
            'sku' => 'FAN-1',
            'stock_qty' => 2,
            'low_stock_threshold' => 1,
            'unit_price' => 10,
        ]);

        $this->actingAs($user)
            ->from(route('admin.warehouse.index'))
            ->post(route('admin.warehouse.movements.store'), [
                'warehouse_product_id' => $product->id,
                'type' => 'in',
                'quantity' => 3,
            ])
            ->assertRedirect(route('admin.warehouse.index'));

        $this->assertSame(5, (int) $product->fresh()->stock_qty);
    }

    public function test_warehouse_movement_for_another_club_product_returns_404(): void
    {
        ['user' => $user] = $this->seedAdmin();
        $otherClub = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Other Club',
            'slug' => 'other-'.Str::random(5),
            'is_active' => true,
        ]);
        $product = WarehouseProduct::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $otherClub->id,
            'name' => 'Μπάλα',
            'sku' => 'BALL-1',
            'stock_qty' => 1,
            'low_stock_threshold' => 1,
            'unit_price' => 8,
        ]);

        $this->actingAs($user)
            ->post(route('admin.warehouse.movements.store'), [
                'warehouse_product_id' => $product->id,
                'type' => 'in',
                'quantity' => 1,
            ])
            ->assertNotFound();

        $this->assertSame(1, (int) $product->fresh()->stock_qty);
    }

    public function test_finance_revenue_can_be_corrected_and_deleted(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdmin();
        $revenue = Revenue::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'created_by' => $user->id,
            'amount' => 20,
            'category' => 'ΧΟΡΗΓΙΕΣ',
            'description' => 'Χορηγία',
            'occurred_on' => '2026-09-01',
            'meta' => ['subcategory' => 'ΧΟΡΗΓΙΕΣ'],
        ]);

        $this->actingAs($user)
            ->from(route('admin.finance.index', ['tab' => 'revenues']))
            ->patch(route('admin.finance.revenues.update', $revenue->id), [
                'amount' => 25,
                'description' => 'Χορηγία ενημέρωση',
                'occurred_on' => '2026-09-02',
            ])
            ->assertRedirect();

        $this->assertSame('25.00', (string) $revenue->fresh()->amount);
        $this->assertSame('Χορηγία ενημέρωση', $revenue->fresh()->description);

        $this->actingAs($user)
            ->from(route('admin.finance.index', ['tab' => 'revenues']))
            ->delete(route('admin.finance.revenues.destroy', $revenue->id))
            ->assertRedirect();

        $this->assertSoftDeleted('revenues', ['id' => $revenue->id]);
    }

    public function test_closed_finance_month_can_be_reopened(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdmin();
        ClosedFinanceMonth::query()->withoutGlobalScopes()->create([
            'club_id' => $club->id,
            'year_month' => '2026-08',
            'closed_by' => $user->id,
            'closed_at' => now(),
        ]);

        $this->actingAs($user)
            ->post(route('admin.finance.reopen-month'), [
                'year_month' => '2026-08',
            ])
            ->assertRedirect(route('admin.finance.index', ['tab' => 'accounts']));

        $this->assertDatabaseMissing('closed_finance_months', [
            'club_id' => $club->id,
            'year_month' => '2026-08',
        ]);
    }

    public function test_cash_account_can_be_deleted(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdmin();
        $account = CashAccount::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'name' => 'Ταμείο',
            'opening_balance' => 0,
        ]);

        $this->actingAs($user)
            ->delete(route('admin.finance.accounts.destroy', $account->id))
            ->assertRedirect(route('admin.finance.index', ['tab' => 'accounts']));

        $this->assertSoftDeleted('cash_accounts', ['id' => $account->id]);
    }

    public function test_transaction_store_creates_one_row_per_selected_month(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdmin();
        $athlete = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Νίκος',
            'last_name' => 'Παππάς',
            'status' => 'active',
            'monthly_fee' => 30,
            'gdpr_consent' => 'pending',
        ]);

        $this->actingAs($user)
            ->post(route('admin.transactions.store'), [
                'athlete_id' => $athlete->id,
                'type' => 'charge',
                'amount' => 30,
                'day' => 5,
                'month' => 9,
                'months' => [9, 10],
                'year' => 2026,
            ])
            ->assertRedirect();

        $this->assertSame(2, AthleteTransaction::query()->withoutGlobalScopes()
            ->where('athlete_id', $athlete->id)
            ->count());
        $this->assertDatabaseHas('athlete_transactions', [
            'athlete_id' => $athlete->id,
            'month' => 9,
            'year' => 2026,
            'type' => 'charge',
        ]);
        $this->assertDatabaseHas('athlete_transactions', [
            'athlete_id' => $athlete->id,
            'month' => 10,
            'year' => 2026,
            'type' => 'charge',
        ]);
    }

    public function test_guest_cannot_erase_gdpr_subject(): void
    {
        $this->post(route('admin.settings.gdpr.erase', (string) Str::uuid()))
            ->assertRedirect(route('login'));
    }

    public function test_gdpr_consent_revoke_and_erase_are_club_scoped(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdmin();
        $athlete = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Μαρία',
            'last_name' => 'Νίκου',
            'email' => 'maria@example.test',
            'status' => 'active',
            'gdpr_consent' => 'full',
            'meta' => ['gdpr_items' => ['personalData' => true, 'photoUse' => true]],
        ]);

        $otherClub = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Other Club',
            'slug' => 'other-'.Str::random(5),
            'is_active' => true,
        ]);
        $foreign = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $otherClub->id,
            'first_name' => 'Άλλος',
            'last_name' => 'Αθλητής',
            'status' => 'active',
            'gdpr_consent' => 'full',
        ]);

        $this->actingAs($user)
            ->post(route('admin.settings.gdpr.consent', $athlete->id))
            ->assertRedirect(route('admin.settings.index', ['tab' => 'amka']));

        $this->assertSame('locked', $athlete->fresh()->gdpr_consent);

        $this->actingAs($user)
            ->post(route('admin.settings.gdpr.erase', $foreign->id))
            ->assertNotFound();

        $this->actingAs($user)
            ->post(route('admin.settings.gdpr.erase', $athlete->id))
            ->assertRedirect(route('admin.settings.index', ['tab' => 'amka']));

        $erased = $athlete->fresh();
        $this->assertSame('Υποκείμενο', $erased->last_name);
        $this->assertSame('Διαγραμμένο', $erased->first_name);
        $this->assertNull($erased->email);
        $this->assertSame('inactive', $erased->status);
        $this->assertSame('Άλλος', $foreign->fresh()->first_name);
    }

    public function test_sensitive_retention_clears_old_inactive_athlete(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdmin();
        ClubSetting::query()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'data_retention_months' => 12,
        ]);
        $athlete = Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Παλιός',
            'last_name' => 'Ανενεργός',
            'status' => 'inactive',
            'enrolled_at' => now()->subMonths(18)->toDateString(),
            'amka_encrypted' => '01010101010',
            'health_card' => true,
            'gdpr_consent' => 'full',
            'meta' => ['allergies' => 'Γύρη'],
        ]);

        $this->actingAs($user)
            ->post(route('admin.settings.gdpr.retention-apply'))
            ->assertRedirect(route('admin.settings.index', ['tab' => 'amka']));

        $fresh = $athlete->fresh();
        $this->assertNull($fresh->amka_encrypted);
        $this->assertFalse((bool) $fresh->health_card);
        $this->assertSame('', $fresh->meta['allergies'] ?? null);
    }

    public function test_catalog_sport_toggle_creates_club_sport(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdmin();

        $this->actingAs($user)
            ->post(route('admin.settings.sports.catalog'), [
                'name' => 'Κολύμβηση',
                'active' => true,
            ])
            ->assertRedirect(route('admin.settings.index', ['tab' => 'sports']));

        $sport = Sport::query()->withoutGlobalScopes()
            ->where('club_id', $club->id)
            ->where('name', 'Κολύμβηση')
            ->first();

        $this->assertNotNull($sport);
        $this->assertTrue((bool) ($sport->meta['active'] ?? false));
    }

    public function test_backup_schedule_is_saved_for_club(): void
    {
        ['club' => $club, 'user' => $user] = $this->seedAdmin();

        $this->actingAs($user)
            ->post(route('admin.settings.backup.schedule'), [
                'kind' => 'weekly',
                'time' => '19:30',
                'weekday' => 2,
                'enabled' => true,
            ])
            ->assertRedirect(route('admin.settings.backup.index'));

        $settings = ClubSetting::query()->where('club_id', $club->id)->first();
        $this->assertSame('weekly', $settings?->profile['backup_schedule']['kind'] ?? null);
        $this->assertSame('19:30', $settings?->profile['backup_schedule']['time'] ?? null);
    }
}
