<?php

namespace Tests\Feature;

use App\Models\LicensePackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LicensePackageControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_sees_license_packages_ordered_by_athlete_cap(): void
    {
        $admin = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_admin' => true,
            'active_club_id' => null,
        ]);

        $this->package('Pro Plus 100', 1000);
        $this->package('Start', 100);
        $this->package('Club', 200);
        $this->package('Start + 50', 150);
        $this->package('Academy', 150);

        $this->actingAs($admin)
            ->get(route('platform.license-packages.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Platform/LicensePackages')
                ->has('packages', 5)
                ->where('packages.0.name', 'Start')
                ->where('packages.0.athlete_cap', 100)
                ->where('packages.1.name', 'Academy')
                ->where('packages.1.athlete_cap', 150)
                ->where('packages.2.name', 'Start + 50')
                ->where('packages.2.athlete_cap', 150)
                ->where('packages.3.name', 'Club')
                ->where('packages.3.athlete_cap', 200)
                ->where('packages.4.name', 'Pro Plus 100')
                ->where('packages.4.athlete_cap', 1000)
            );

        $this->actingAs($admin)
            ->get(route('platform.clubs.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Platform/Clubs')
                ->has('packages', 5)
                ->where('packages.0.name', 'Start')
                ->where('packages.1.name', 'Academy')
                ->where('packages.2.name', 'Start + 50')
                ->where('packages.3.name', 'Club')
                ->where('packages.4.name', 'Pro Plus 100')
            );
    }

    private function package(string $name, int $athleteCap): LicensePackage
    {
        return LicensePackage::query()->create([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'athlete_cap' => $athleteCap,
            'modules' => ['*'],
            'is_active' => true,
        ]);
    }
}
