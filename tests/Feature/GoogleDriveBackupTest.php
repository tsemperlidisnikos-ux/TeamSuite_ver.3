<?php

namespace Tests\Feature;

use App\Jobs\ClubBackupJob;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\User;
use App\Services\Backup\BackupRetentionService;
use App\Services\Backup\ClubBackupProgress;
use App\Services\Backup\GoogleDriveBackupService;
use App\Services\Backup\TeamSuiteClubExporter;
use App\Services\Backup\TeamSuitePlatformExporter;
use App\Services\Platform\PlatformConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GoogleDriveBackupTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_google_drive_connect(): void
    {
        $this->get(route('platform.backup.google-drive.connect'))
            ->assertRedirect(route('login'));
    }

    public function test_club_admin_cannot_connect_google_drive(): void
    {
        $club = $this->makeClub('Alpha');
        $user = $this->makeClubAdmin($club);

        $this->actingAs($user)
            ->get(route('platform.backup.google-drive.connect'))
            ->assertForbidden();
    }

    public function test_connect_redirects_to_google_when_oauth_is_configured(): void
    {
        $this->configureOauth();
        $admin = $this->makePlatformAdmin();

        $response = $this->actingAs($admin)
            ->get(route('platform.backup.google-drive.connect'));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        $this->assertStringContainsString('access_type=offline', $location);
        $this->assertStringContainsString(urlencode(route('platform.backup.google-drive.callback')), $location);
    }

    public function test_connect_without_secrets_returns_to_drive_panel_with_error(): void
    {
        config([
            'services.google_drive.client_id' => null,
            'services.google_drive.client_secret' => null,
        ]);
        $admin = $this->makePlatformAdmin();

        $this->actingAs($admin)
            ->get(route('platform.backup.google-drive.connect'))
            ->assertRedirect(route('platform.dashboard').'?tab=backup&item=gdrive')
            ->assertSessionHas('error', 'Ορίστε GOOGLE_DRIVE_CLIENT_ID και GOOGLE_DRIVE_CLIENT_SECRET.');
    }

    public function test_oauth_callback_stores_encrypted_refresh_token(): void
    {
        $this->configureOauth();
        $this->fakeGoogleDrive();
        $admin = $this->makePlatformAdmin();

        $state = $this->oauthStateFromConnect($admin);

        $this->actingAs($admin)
            ->get(route('platform.backup.google-drive.callback', [
                'code' => 'auth-code',
                'state' => $state,
            ]))
            ->assertRedirect(route('platform.dashboard').'?tab=backup&item=gdrive')
            ->assertSessionHas('success', 'Το Google Drive συνδέθηκε.');

        $drive = app(PlatformConfigService::class)->get()['googleDriveBackup'];
        $this->assertTrue($drive['connected']);
        $this->assertTrue($drive['enabled']);
        $this->assertSame('drive@example.com', $drive['email']);
        $this->assertSame('root-folder', $drive['rootFolderId']);
        $this->assertNotSame('', $drive['refreshTokenEnc']);
        $this->assertSame('refresh-token', Crypt::decryptString($drive['refreshTokenEnc']));
        Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/token');
    }

    public function test_oauth_callback_rejects_connection_without_drive_scope(): void
    {
        $this->configureOauth();
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'access-token',
                'refresh_token' => 'refresh-token',
                'scope' => 'email https://www.googleapis.com/auth/userinfo.email openid',
            ]),
        ]);
        $admin = $this->makePlatformAdmin();
        $state = $this->oauthStateFromConnect($admin);

        $this->actingAs($admin)
            ->get(route('platform.backup.google-drive.callback', [
                'code' => 'auth-code',
                'state' => $state,
            ]))
            ->assertRedirect(route('platform.dashboard').'?tab=backup&item=gdrive')
            ->assertSessionHas('error', GoogleDriveBackupService::MISSING_DRIVE_SCOPE_MESSAGE);

        $drive = app(PlatformConfigService::class)->get()['googleDriveBackup'];
        $this->assertFalse($drive['connected']);
        $this->assertSame('', $drive['refreshTokenEnc']);
    }

    public function test_oauth_callback_rejects_invalid_state(): void
    {
        $this->configureOauth();
        $admin = $this->makePlatformAdmin();

        $this->actingAs($admin)
            ->get(route('platform.backup.google-drive.callback', [
                'code' => 'auth-code',
                'state' => 'invalid',
            ]))
            ->assertRedirect(route('platform.dashboard').'?tab=backup&item=gdrive')
            ->assertSessionHas('error', 'Άκυρο ή ληγμένο OAuth state. Δοκιμάστε ξανά τη σύνδεση.');

        $this->assertFalse(app(PlatformConfigService::class)->get()['googleDriveBackup']['connected']);
    }

    public function test_dashboard_and_status_omit_refresh_token(): void
    {
        $this->storeConnectedDrive();
        $admin = $this->makePlatformAdmin();

        $this->actingAs($admin)
            ->get(route('platform.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Platform/Dashboard')
                ->missing('platformConfig.googleDriveBackup.refreshTokenEnc')
                ->where('platformConfig.googleDriveBackup.connected', true)
                ->where('platformConfig.googleDriveBackup.email', 'drive@example.com')
            );

        $this->actingAs($admin)
            ->getJson(route('platform.backup.google-drive.status'))
            ->assertOk()
            ->assertJsonMissing(['refreshTokenEnc' => app(PlatformConfigService::class)->get()['googleDriveBackup']['refreshTokenEnc']])
            ->assertJsonPath('connected', true)
            ->assertJsonMissingPath('refreshTokenEnc');
    }

    public function test_platform_export_omits_refresh_token(): void
    {
        $this->storeConnectedDrive();
        $this->makeClub('Alpha');

        $payload = app(TeamSuitePlatformExporter::class)->export();

        $this->assertArrayNotHasKey('refreshTokenEnc', $payload['platformConfig']['googleDriveBackup']);
        $this->assertTrue($payload['platformConfig']['googleDriveBackup']['connected']);
    }

    public function test_settings_update_cannot_overwrite_refresh_token(): void
    {
        $this->storeConnectedDrive();
        $admin = $this->makePlatformAdmin();
        $before = app(PlatformConfigService::class)->get()['googleDriveBackup']['refreshTokenEnc'];

        $this->actingAs($admin)
            ->post(route('platform.settings.update'), [
                'googleDriveBackup' => [
                    'refreshTokenEnc' => 'stolen',
                    'connected' => false,
                    'enabled' => true,
                ],
            ])
            ->assertRedirect();

        $drive = app(PlatformConfigService::class)->get()['googleDriveBackup'];
        $this->assertSame($before, $drive['refreshTokenEnc']);
        $this->assertTrue($drive['connected']);
    }

    public function test_disconnect_clears_refresh_token(): void
    {
        $this->storeConnectedDrive();
        $admin = $this->makePlatformAdmin();

        $this->actingAs($admin)
            ->post(route('platform.backup.google-drive.disconnect'))
            ->assertRedirect(route('platform.dashboard').'?tab=backup&item=gdrive');

        $drive = app(PlatformConfigService::class)->get()['googleDriveBackup'];
        $this->assertFalse($drive['connected']);
        $this->assertSame('', $drive['refreshTokenEnc']);
        $this->assertFalse($drive['enabled']);
    }

    public function test_scheduled_job_uploads_club_backup_when_drive_is_enabled(): void
    {
        $this->configureOauth();
        $this->fakeGoogleDrive();
        $this->storeConnectedDrive();
        Storage::fake('local');
        $club = $this->makeClub('Alpha Club');
        Athlete::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'first_name' => 'Μαρία',
            'last_name' => 'Ιωάννου',
            'status' => 'active',
        ]);

        (new ClubBackupJob)->handle(
            app(TeamSuiteClubExporter::class),
            app(GoogleDriveBackupService::class),
            app(ClubBackupProgress::class),
            app(BackupRetentionService::class),
        );

        $this->assertNotEmpty(Storage::disk('local')->files('backups/'.$club->slug));
        $drive = app(PlatformConfigService::class)->get()['googleDriveBackup'];
        $this->assertSame([$club->id], $drive['lastClubs']);
        $this->assertNotNull($drive['lastUploadAt']);
        $this->assertNull($drive['lastError']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'googleapis.com/upload/drive/v3/files'));
    }

    public function test_scheduled_job_skips_drive_when_upload_is_disabled(): void
    {
        $this->configureOauth();
        Http::preventStrayRequests();
        Http::fake();
        $this->storeConnectedDrive(['enabled' => false]);
        Storage::fake('local');
        $club = $this->makeClub('Alpha Club');

        (new ClubBackupJob)->handle(
            app(TeamSuiteClubExporter::class),
            app(GoogleDriveBackupService::class),
            app(ClubBackupProgress::class),
            app(BackupRetentionService::class),
        );

        $this->assertNotEmpty(Storage::disk('local')->files('backups/'.$club->slug));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'googleapis.com/upload/drive/v3/files'));
        $this->assertSame([], app(PlatformConfigService::class)->get()['googleDriveBackup']['lastClubs']);
    }

    public function test_manual_upload_sends_latest_local_backup(): void
    {
        $this->configureOauth();
        $this->fakeGoogleDrive();
        $this->storeConnectedDrive();
        Storage::fake('local');
        $club = $this->makeClub('Alpha Club');
        Storage::disk('local')->put(
            'backups/'.$club->slug.'/2026-12-19_02-00.json',
            json_encode(['scope' => 'club', 'sourceClubId' => $club->id]),
        );
        $admin = $this->makePlatformAdmin();

        $this->actingAs($admin)
            ->post(route('platform.backup.google-drive.upload'))
            ->assertRedirect(route('platform.dashboard').'?tab=backup&item=gdrive')
            ->assertSessionHas('success');

        $this->assertSame([$club->id], app(PlatformConfigService::class)->get()['googleDriveBackup']['lastClubs']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'googleapis.com/upload/drive/v3/files'));
    }

    public function test_manual_upload_creates_club_backup_when_local_file_is_missing(): void
    {
        $this->configureOauth();
        $this->fakeGoogleDrive();
        $this->storeConnectedDrive();
        Storage::fake('local');
        $club = $this->makeClub('Alpha Club');
        $admin = $this->makePlatformAdmin();

        $this->actingAs($admin)
            ->post(route('platform.backup.google-drive.upload'))
            ->assertRedirect(route('platform.dashboard').'?tab=backup&item=gdrive')
            ->assertSessionHas('success', 'Ανέβηκαν 1 αντίγραφα συλλόγων στο Google Drive.');

        $this->assertNotEmpty(Storage::disk('local')->files('backups/'.$club->slug));
        $this->assertSame([$club->id], app(PlatformConfigService::class)->get()['googleDriveBackup']['lastClubs']);
        $this->assertDatabaseHas('club_backups', [
            'club_id' => $club->id,
            'source' => 'drive',
            'status' => 'exported',
        ]);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'googleapis.com/upload/drive/v3/files'));
    }

    private function configureOauth(): void
    {
        config([
            'services.google_drive.client_id' => 'drive-client',
            'services.google_drive.client_secret' => 'drive-secret',
            'services.google_drive.redirect_uri' => null,
        ]);
    }

    private function fakeGoogleDrive(): void
    {
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $url = $request->url();

            if ($url === 'https://oauth2.googleapis.com/token') {
                return Http::response([
                    'access_token' => 'access-token',
                    'refresh_token' => 'refresh-token',
                    'scope' => GoogleDriveBackupService::DRIVE_FILE_SCOPE.' https://www.googleapis.com/auth/userinfo.email',
                ]);
            }

            if (str_starts_with($url, 'https://www.googleapis.com/oauth2/v2/userinfo')) {
                return Http::response(['email' => 'drive@example.com']);
            }

            if (str_starts_with($url, 'https://www.googleapis.com/drive/v3/files') && $request->method() === 'GET') {
                return Http::response(['files' => []]);
            }

            if ($url === 'https://www.googleapis.com/drive/v3/files' && $request->method() === 'POST') {
                $name = (string) $request['name'];

                return Http::response([
                    'id' => $name === GoogleDriveBackupService::ROOT_FOLDER_NAME ? 'root-folder' : 'club-folder',
                ]);
            }

            if (str_contains($url, 'googleapis.com/upload/drive/v3/files')) {
                return Http::response(['id' => 'file-1']);
            }

            return Http::response(['error' => 'unexpected '.$url], 500);
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function storeConnectedDrive(array $overrides = []): void
    {
        app(PlatformConfigService::class)->update([
            'googleDriveBackup' => array_merge([
                'enabled' => true,
                'email' => 'drive@example.com',
                'rootFolderId' => 'root-folder',
                'rootFolderName' => GoogleDriveBackupService::ROOT_FOLDER_NAME,
                'refreshTokenEnc' => Crypt::encryptString('refresh-token'),
            ], $overrides),
        ]);
    }

    private function oauthStateFromConnect(User $admin): string
    {
        $response = $this->actingAs($admin)
            ->get(route('platform.backup.google-drive.connect'));
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return (string) ($query['state'] ?? '');
    }

    private function makePlatformAdmin(): User
    {
        return User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'is_platform_admin' => true,
            'active_club_id' => null,
        ]);
    }

    private function makeClub(string $name): Club
    {
        return Club::query()->create([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::random(4),
            'is_active' => true,
        ]);
    }

    private function makeClubAdmin(Club $club): User
    {
        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'is_platform_admin' => false,
            'active_club_id' => $club->id,
        ]);
        $user->clubs()->attach($club->id, ['role' => 'admin', 'is_active' => true]);

        return $user;
    }
}
