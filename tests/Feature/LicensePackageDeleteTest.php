<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\LicensePackage;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LicensePackageDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_can_delete_an_unused_license_package(): void
    {
        $admin = $this->platformAdmin();
        $package = $this->package('Start');

        $this->actingAs($admin)
            ->delete(route('platform.license-packages.destroy', $package->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('license_packages', ['id' => $package->id]);
    }

    public function test_platform_admin_cannot_delete_a_license_package_assigned_to_a_club(): void
    {
        $admin = $this->platformAdmin();
        $package = $this->package('Club Plan');
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Assigned Club',
            'slug' => 'assigned-'.Str::random(4),
            'license_package_id' => $package->id,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->from(route('platform.license-packages.index'))
            ->delete(route('platform.license-packages.destroy', $package->id))
            ->assertRedirect(route('platform.license-packages.index'))
            ->assertSessionHas('error', 'Το πακέτο χρησιμοποιείται από σύλλογο και δεν μπορεί να διαγραφεί.');

        $this->assertDatabaseHas('license_packages', ['id' => $package->id]);
        $this->assertDatabaseHas('clubs', [
            'id' => $club->id,
            'license_package_id' => $package->id,
        ]);
    }

    public function test_club_admin_cannot_delete_a_license_package(): void
    {
        $club = Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Club Admin Club',
            'slug' => 'club-admin-'.Str::random(4),
            'is_active' => true,
        ]);
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, [
            'role' => Roles::ADMIN,
            'permissions' => json_encode([]),
            'finance_own_entries_only' => false,
            'is_active' => true,
        ]);
        $package = $this->package('Protected');

        $this->actingAs($user)
            ->delete(route('platform.license-packages.destroy', $package->id))
            ->assertForbidden();

        $this->assertDatabaseHas('license_packages', ['id' => $package->id]);
    }

    private function platformAdmin(): User
    {
        return User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_admin' => true,
            'active_club_id' => null,
        ]);
    }

    private function package(string $name): LicensePackage
    {
        return LicensePackage::query()->create([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'athlete_cap' => 100,
            'modules' => ['*'],
            'is_active' => true,
        ]);
    }
}
