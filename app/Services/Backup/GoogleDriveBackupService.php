<?php

namespace App\Services\Backup;

use App\Models\Club;
use App\Models\ClubBackup;
use App\Models\User;
use App\Services\Platform\PlatformConfigService;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class GoogleDriveBackupService
{
    public const ROOT_FOLDER_NAME = 'TeamSuite-Backups';

    public const DRIVE_FILE_SCOPE = 'https://www.googleapis.com/auth/drive.file';

    public const MISSING_DRIVE_SCOPE_MESSAGE = 'Η Google δεν έδωσε άδεια για το Drive. Συνδεθείτε ξανά και τσεκάρετε το κουτάκι του Google Drive.';

    private const DRIVE_SCOPE = 'https://www.googleapis.com/auth/drive.file https://www.googleapis.com/auth/userinfo.email';

    public function __construct(
        private readonly PlatformConfigService $config,
        private readonly TeamSuiteClubExporter $exporter,
    ) {}

    public function oauthConfigured(): bool
    {
        return filled(config('services.google_drive.client_id'))
            && filled(config('services.google_drive.client_secret'));
    }

    public function redirectUri(): string
    {
        $override = trim((string) config('services.google_drive.redirect_uri'));
        if ($override !== '') {
            return rtrim($override, '/');
        }

        return route('platform.backup.google-drive.callback');
    }

    /**
     * @return array{
     *     oauthConfigured: bool,
     *     connected: bool,
     *     enabled: bool,
     *     email: string,
     *     rootFolderId: string,
     *     rootFolderName: string,
     *     rootFolderUrl: string,
     *     excludeClubIds: list<string>,
     *     lastUploadAt: ?string,
     *     lastError: ?string,
     *     lastClubs: list<string>,
     *     redirectUri: string
     * }
     */
    public function publicStatus(): array
    {
        $drive = $this->settings();
        $folderId = (string) ($drive['rootFolderId'] ?? '');

        return [
            'oauthConfigured' => $this->oauthConfigured(),
            'connected' => $this->refreshToken() !== '',
            'enabled' => (bool) ($drive['enabled'] ?? false),
            'email' => (string) ($drive['email'] ?? ''),
            'rootFolderId' => $folderId,
            'rootFolderName' => (string) ($drive['rootFolderName'] ?? self::ROOT_FOLDER_NAME),
            'rootFolderUrl' => $folderId !== '' ? 'https://drive.google.com/drive/folders/'.$folderId : '',
            'excludeClubIds' => array_values($drive['excludeClubIds'] ?? []),
            'lastUploadAt' => isset($drive['lastUploadAt']) && is_string($drive['lastUploadAt'])
                ? $drive['lastUploadAt']
                : null,
            'lastError' => isset($drive['lastError']) && is_string($drive['lastError'])
                ? $this->friendlyError($drive['lastError'])
                : null,
            'lastClubs' => array_values($drive['lastClubs'] ?? []),
            'redirectUri' => $this->redirectUri(),
        ];
    }

    public function authorizationUrl(User $user): string
    {
        if (! $this->oauthConfigured()) {
            throw new RuntimeException('Ορίστε GOOGLE_DRIVE_CLIENT_ID και GOOGLE_DRIVE_CLIENT_SECRET.');
        }

        $nonce = Str::random(40);
        $expiresAt = now()->addMinutes(15)->getTimestamp();
        Cache::put($this->oauthCacheKey($nonce), (string) $user->id, now()->addMinutes(15));

        $payload = $nonce.'|'.$expiresAt.'|'.$user->id;
        $state = rtrim(strtr(base64_encode(json_encode([
            'n' => $nonce,
            'e' => $expiresAt,
            'u' => (string) $user->id,
            's' => hash_hmac('sha256', $payload, (string) config('app.key')),
        ], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => (string) config('services.google_drive.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => self::DRIVE_SCOPE,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    public function completeOAuth(string $code, string $state, User $user): void
    {
        $parsed = $this->readState($state);
        if ($parsed === null || $parsed['user_id'] !== (string) $user->id) {
            throw new RuntimeException('Άκυρο ή ληγμένο OAuth state. Δοκιμάστε ξανά τη σύνδεση.');
        }

        $cachedUserId = Cache::pull($this->oauthCacheKey($parsed['nonce']));
        if (! is_string($cachedUserId) || $cachedUserId !== (string) $user->id) {
            throw new RuntimeException('Το OAuth state δεν ταιριάζει. Δοκιμάστε ξανά τη σύνδεση.');
        }

        $tokens = $this->exchangeCode($code);
        if (! $this->scopeIncludesDrive($this->grantedScope($tokens))) {
            throw new RuntimeException(self::MISSING_DRIVE_SCOPE_MESSAGE);
        }

        $refresh = (string) ($tokens['refresh_token'] ?? '');
        if ($refresh === '') {
            $refresh = $this->refreshToken();
        }
        if ($refresh === '') {
            throw new RuntimeException('Η Google δεν έδωσε refresh token. Ξανασυνδεθείτε.');
        }

        $access = (string) $tokens['access_token'];
        $email = $this->userEmail($access);
        $settings = $this->settings();
        $rootName = $this->sanitizeFolderName(
            (string) ($settings['rootFolderName'] ?? self::ROOT_FOLDER_NAME),
            self::ROOT_FOLDER_NAME,
        );
        $rootFolderId = trim((string) ($settings['rootFolderId'] ?? ''));
        if ($rootFolderId === '') {
            $rootFolderId = $this->ensureFolder($access, $rootName);
        }

        $this->storeSettings([
            'enabled' => true,
            'connected' => true,
            'email' => $email,
            'rootFolderId' => $rootFolderId,
            'rootFolderName' => $rootName,
            'refreshTokenEnc' => Crypt::encryptString($refresh),
            'lastError' => null,
        ]);
    }

    public function disconnect(): void
    {
        $this->storeSettings([
            'enabled' => false,
            'connected' => false,
            'email' => '',
            'refreshTokenEnc' => '',
            'lastError' => null,
        ]);
    }

    /**
     * @param  array{enabled?: bool, rootFolderId?: string, excludeClubIds?: list<string>}  $patch
     */
    public function updateSettings(array $patch): void
    {
        $next = [];
        if (array_key_exists('enabled', $patch)) {
            $next['enabled'] = (bool) $patch['enabled'];
        }
        if (array_key_exists('rootFolderId', $patch)) {
            $next['rootFolderId'] = trim((string) $patch['rootFolderId']);
        }
        if (array_key_exists('excludeClubIds', $patch) && is_array($patch['excludeClubIds'])) {
            $next['excludeClubIds'] = $patch['excludeClubIds'];
        }
        if ($next !== []) {
            $this->storeSettings($next);
        }
    }

    public function shouldUploadClub(string $clubId, bool $ignoreEnabled = false): bool
    {
        $status = $this->publicStatus();
        if (! $status['connected']) {
            return false;
        }
        if (! $ignoreEnabled && ! $status['enabled']) {
            return false;
        }

        return ! in_array($clubId, $status['excludeClubIds'], true);
    }

    public function uploadClubJson(Club $club, string $json, ?DateTimeInterface $at = null): void
    {
        $at ??= now();
        $access = $this->accessToken();
        $rootId = $this->rootFolderId($access);
        $folderName = $this->sanitizeFolderName((string) $club->name, (string) $club->id);
        $clubFolderId = $this->ensureFolder($access, $folderName, $rootId);
        $fileName = $folderName.' '.$at->format('Y-m-d_H-i').'.json';
        $this->uploadJsonFile($access, $clubFolderId, $fileName, $json);
    }

    public function uploadPlatformJson(string $json, ?DateTimeInterface $at = null): void
    {
        $at ??= now();
        $access = $this->accessToken();
        $rootId = $this->rootFolderId($access);
        $this->uploadJsonFile($access, $rootId, 'TeamSuite platform '.$at->format('Y-m-d_H-i').'.json', $json);
    }

    public function deleteExpiredBackups(DateTimeInterface $cutoff): void
    {
        $access = $this->accessToken();
        $rootId = $this->rootFolderId($access);
        $this->deleteExpiredJsonInFolder($access, $rootId, $cutoff);

        foreach ($this->listChildren($access, $rootId, true) as $folder) {
            $this->deleteExpiredJsonInFolder($access, $folder['id'], $cutoff);
        }
    }

    /**
     * @return array{uploaded: list<string>, error: ?string}
     */
    public function uploadLatestLocalBackups(bool $ignoreEnabled = false): array
    {
        $uploaded = [];
        $error = null;

        try {
            Club::query()->where('is_active', true)->each(function (Club $club) use (&$uploaded, $ignoreEnabled) {
                if (! $this->shouldUploadClub((string) $club->id, $ignoreEnabled)) {
                    return;
                }
                $json = $this->latestLocalBackupJson($club) ?? $this->exportAndStoreClubBackup($club);
                if ($json === '') {
                    return;
                }
                $this->uploadClubJson($club, $json, now());
                $uploaded[] = (string) $club->id;
            });
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        $this->recordUploadResult($uploaded, $error);

        return ['uploaded' => $uploaded, 'error' => $error];
    }

    public function writeTestFile(): void
    {
        $access = $this->accessToken();
        $rootId = $this->rootFolderId($access);
        $this->uploadJsonFile(
            $access,
            $rootId,
            '_teamsuite-connection.json',
            json_encode([
                'ok' => true,
                'at' => now()->toIso8601String(),
                'message' => 'TeamSuite Drive connection test',
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}',
        );
        $this->storeSettings(['lastError' => null]);
    }

    /**
     * @param  list<string>  $uploadedClubIds
     */
    public function recordUploadResult(array $uploadedClubIds, ?string $error): void
    {
        $this->storeSettings([
            'lastUploadAt' => $error === null && $uploadedClubIds !== []
                ? now()->toIso8601String()
                : ($this->settings()['lastUploadAt'] ?? null),
            'lastError' => $this->friendlyError($error),
            'lastClubs' => $uploadedClubIds,
        ]);
    }

    public function friendlyError(?string $error): ?string
    {
        if ($error === null || trim($error) === '') {
            return null;
        }

        $normalized = mb_strtolower($error);
        if (str_contains($normalized, 'insufficient authentication scopes') || str_contains($normalized, 'insufficientpermissions')) {
            return self::MISSING_DRIVE_SCOPE_MESSAGE;
        }
        if (str_contains($normalized, 'expired or revoked')) {
            return 'Η σύνδεση Google Drive έληξε ή ανακλήθηκε. Συνδεθείτε ξανά.';
        }

        return $error;
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $stored = $this->config->get()['googleDriveBackup'] ?? [];

        return is_array($stored) ? $stored : $this->config->defaultGoogleDriveBackup();
    }

    /**
     * @param  array<string, mixed>  $patch
     */
    private function storeSettings(array $patch): void
    {
        $this->config->update(['googleDriveBackup' => $patch]);
    }

    private function refreshToken(): string
    {
        $encrypted = (string) ($this->settings()['refreshTokenEnc'] ?? '');
        if ($encrypted === '') {
            return '';
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (\Throwable) {
            return '';
        }
    }

    private function accessToken(): string
    {
        $refresh = $this->refreshToken();
        if ($refresh === '') {
            throw new RuntimeException('Δεν υπάρχει συνδεδεμένο Google Drive.');
        }

        $response = $this->http()
            ->asForm()
            ->post('https://oauth2.googleapis.com/token', [
                'client_id' => (string) config('services.google_drive.client_id'),
                'client_secret' => (string) config('services.google_drive.client_secret'),
                'refresh_token' => $refresh,
                'grant_type' => 'refresh_token',
            ]);

        $json = $response->json();
        $token = is_array($json) ? (string) ($json['access_token'] ?? '') : '';
        if (! $response->successful() || $token === '') {
            $message = is_array($json)
                ? (string) ($json['error_description'] ?? $json['error'] ?? '')
                : '';
            throw new RuntimeException($message !== '' ? $message : 'Λήξη σύνδεσης Google Drive. Συνδεθείτε ξανά.');
        }

        return $token;
    }

    /**
     * @return array{access_token: string, refresh_token: string, scope: string}
     */
    private function exchangeCode(string $code): array
    {
        $response = $this->http()
            ->asForm()
            ->post('https://oauth2.googleapis.com/token', [
                'code' => $code,
                'client_id' => (string) config('services.google_drive.client_id'),
                'client_secret' => (string) config('services.google_drive.client_secret'),
                'redirect_uri' => $this->redirectUri(),
                'grant_type' => 'authorization_code',
            ]);

        $json = $response->json();
        if (! $response->successful() || ! is_array($json) || empty($json['access_token'])) {
            $message = is_array($json)
                ? (string) ($json['error_description'] ?? $json['error'] ?? '')
                : '';
            throw new RuntimeException($message !== '' ? $message : 'Αποτυχία ανταλλαγής Google token.');
        }

        return [
            'access_token' => (string) $json['access_token'],
            'refresh_token' => isset($json['refresh_token']) ? (string) $json['refresh_token'] : '',
            'scope' => isset($json['scope']) && is_string($json['scope']) ? $json['scope'] : '',
        ];
    }

    /**
     * @param  array{access_token: string, refresh_token: string, scope: string}  $tokens
     */
    private function grantedScope(array $tokens): string
    {
        if ($tokens['scope'] !== '') {
            return $tokens['scope'];
        }

        $response = $this->http()->get('https://oauth2.googleapis.com/tokeninfo', [
            'access_token' => $tokens['access_token'],
        ]);
        $json = $response->json();

        return is_array($json) && isset($json['scope']) && is_string($json['scope'])
            ? $json['scope']
            : '';
    }

    private function scopeIncludesDrive(string $scope): bool
    {
        return in_array(self::DRIVE_FILE_SCOPE, preg_split('/\s+/', trim($scope)) ?: [], true);
    }

    private function userEmail(string $accessToken): string
    {
        $response = $this->driveHttp($accessToken)
            ->get('https://www.googleapis.com/oauth2/v2/userinfo');
        $json = $response->json();

        return is_array($json) ? (string) ($json['email'] ?? '') : '';
    }

    private function rootFolderId(string $accessToken): string
    {
        $settings = $this->settings();
        $existing = trim((string) ($settings['rootFolderId'] ?? ''));
        if ($existing !== '') {
            return $existing;
        }

        $name = $this->sanitizeFolderName(
            (string) ($settings['rootFolderName'] ?? self::ROOT_FOLDER_NAME),
            self::ROOT_FOLDER_NAME,
        );
        $id = $this->ensureFolder($accessToken, $name);
        $this->storeSettings(['rootFolderId' => $id, 'rootFolderName' => $name]);

        return $id;
    }

    private function ensureFolder(string $accessToken, string $name, ?string $parentId = null): string
    {
        if ($parentId) {
            $existing = $this->findChild($accessToken, $parentId, $name, true);
            if ($existing !== null) {
                return $existing;
            }
        }

        $payload = [
            'name' => $name,
            'mimeType' => 'application/vnd.google-apps.folder',
        ];
        if ($parentId) {
            $payload['parents'] = [$parentId];
        }

        $response = $this->driveHttp($accessToken)
            ->post('https://www.googleapis.com/drive/v3/files', $payload);
        $json = $response->json();
        $id = is_array($json) ? (string) ($json['id'] ?? '') : '';
        if (! $response->successful() || $id === '') {
            $message = is_array($json) ? (string) data_get($json, 'error.message', '') : '';
            throw new RuntimeException($message !== '' ? $message : 'Αποτυχία δημιουργίας φακέλου Drive.');
        }

        return $id;
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function listChildren(string $accessToken, string $parentId, bool $folders): array
    {
        $mime = $folders
            ? "mimeType = 'application/vnd.google-apps.folder'"
            : "mimeType != 'application/vnd.google-apps.folder'";
        $query = sprintf(
            "'%s' in parents and %s and trashed = false",
            $this->escapeDriveQuery($parentId),
            $mime,
        );
        $children = [];
        $pageToken = null;

        do {
            $params = [
                'pageSize' => 100,
                'fields' => 'nextPageToken,files(id,name)',
                'q' => $query,
            ];
            if (is_string($pageToken) && $pageToken !== '') {
                $params['pageToken'] = $pageToken;
            }

            $response = $this->driveHttp($accessToken)->get('https://www.googleapis.com/drive/v3/files', $params);
            $json = $response->json();
            if (! $response->successful()) {
                $message = is_array($json) ? (string) data_get($json, 'error.message', '') : '';
                throw new RuntimeException($message !== '' ? $message : 'Αποτυχία ανάγνωσης αρχείων Drive.');
            }

            foreach (is_array($json['files'] ?? null) ? $json['files'] : [] as $file) {
                if (! is_array($file)) {
                    continue;
                }
                $id = (string) ($file['id'] ?? '');
                $name = (string) ($file['name'] ?? '');
                if ($id !== '' && $name !== '') {
                    $children[] = ['id' => $id, 'name' => $name];
                }
            }

            $pageToken = is_array($json) ? (string) ($json['nextPageToken'] ?? '') : '';
        } while ($pageToken !== '');

        return $children;
    }

    private function deleteExpiredJsonInFolder(string $accessToken, string $folderId, DateTimeInterface $cutoff): void
    {
        foreach ($this->listChildren($accessToken, $folderId, false) as $file) {
            if (! preg_match('/(\d{4}-\d{2}-\d{2})_(\d{2})-(\d{2})\.json$/', $file['name'], $parts)) {
                continue;
            }
            $stampedAt = CarbonImmutable::createFromFormat(
                'Y-m-d H:i',
                $parts[1].' '.$parts[2].':'.$parts[3],
                (string) config('app.timezone'),
            );
            if ($stampedAt === false || ! $stampedAt->lt($cutoff)) {
                continue;
            }

            $response = $this->driveHttp($accessToken)->delete('https://www.googleapis.com/drive/v3/files/'.$file['id']);
            if (! $response->successful() && $response->status() !== 404) {
                $message = (string) data_get($response->json(), 'error.message', '');
                throw new RuntimeException($message !== '' ? $message : 'Αποτυχία διαγραφής παλιού αντιγράφου από το Drive.');
            }
        }
    }

    private function findChild(string $accessToken, string $parentId, string $name, bool $folder): ?string
    {
        $mime = $folder
            ? "mimeType = 'application/vnd.google-apps.folder'"
            : "mimeType != 'application/vnd.google-apps.folder'";
        $query = sprintf(
            "'%s' in parents and name = '%s' and %s and trashed = false",
            $this->escapeDriveQuery($parentId),
            $this->escapeDriveQuery($name),
            $mime,
        );

        $response = $this->driveHttp($accessToken)
            ->get('https://www.googleapis.com/drive/v3/files', [
                'pageSize' => 5,
                'fields' => 'files(id,name)',
                'q' => $query,
            ]);
        $json = $response->json();
        if (! $response->successful()) {
            $message = is_array($json) ? (string) data_get($json, 'error.message', '') : '';
            throw new RuntimeException($message !== '' ? $message : 'Αποτυχία αναζήτησης στο Drive.');
        }

        $id = is_array($json) ? (string) data_get($json, 'files.0.id', '') : '';

        return $id !== '' ? $id : null;
    }

    private function uploadJsonFile(string $accessToken, string $parentId, string $fileName, string $jsonText): void
    {
        $existing = $this->findChild($accessToken, $parentId, $fileName, false);
        if ($existing !== null) {
            $response = $this->driveHttp($accessToken)
                ->withBody($jsonText, 'application/json; charset=UTF-8')
                ->patch('https://www.googleapis.com/upload/drive/v3/files/'.$existing.'?uploadType=media');
            if (! $response->successful()) {
                $message = (string) data_get($response->json(), 'error.message', '');
                throw new RuntimeException($message !== '' ? $message : 'Αποτυχία ενημέρωσης αρχείου στο Drive.');
            }

            return;
        }

        $boundary = 'teamsuite_'.Str::random(16);
        $meta = json_encode(['name' => $fileName, 'parents' => [$parentId]], JSON_UNESCAPED_UNICODE);
        $body = "--{$boundary}\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n{$meta}\r\n"
            ."--{$boundary}\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n{$jsonText}\r\n"
            ."--{$boundary}--";

        $response = $this->driveHttp($accessToken)
            ->withBody($body, 'multipart/related; boundary='.$boundary)
            ->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart');
        if (! $response->successful()) {
            $message = (string) data_get($response->json(), 'error.message', '');
            throw new RuntimeException($message !== '' ? $message : 'Αποτυχία ανεβάσματος στο Drive.');
        }
    }

    private function latestLocalBackupJson(Club $club): ?string
    {
        $files = Storage::disk('local')->files('backups/'.$club->slug);
        $jsonFiles = array_values(array_filter($files, fn (string $path) => str_ends_with($path, '.json')));
        if ($jsonFiles === []) {
            return null;
        }
        rsort($jsonFiles);

        $json = Storage::disk('local')->get($jsonFiles[0]);

        return is_string($json) && $json !== '' ? $json : null;
    }

    private function exportAndStoreClubBackup(Club $club): string
    {
        $payload = $this->exporter->export($club);
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (! is_string($json) || $json === '') {
            return '';
        }

        $filename = 'backups/'.$club->slug.'/'.now()->format('Y-m-d_H-i').'.json';
        Storage::disk('local')->put($filename, $json);

        ClubBackup::query()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $club->id,
            'scope' => 'club',
            'source' => 'drive',
            'storage_path' => $filename,
            'exported_at' => now(),
            'source_club_id' => $club->id,
            'status' => 'exported',
            'dry_run_counts' => [
                'students' => count($payload['appData']['students'] ?? []),
                'classes' => count($payload['appData']['classes'] ?? []),
                'announcements' => count($payload['appData']['announcements'] ?? []),
                'transactions' => count($payload['appData']['transactions'] ?? []),
            ],
        ]);

        return $json;
    }

    public function sanitizeFolderName(string $raw, string $fallback): string
    {
        $cleaned = trim(preg_replace('/\s+/', ' ', str_replace(['\\', '/', ':', '*', '?', '"', '<', '>', '|'], '-', $raw)) ?? '');
        $cleaned = Str::limit($cleaned, 80, '');

        return $cleaned !== '' ? $cleaned : $fallback;
    }

    private function escapeDriveQuery(string $value): string
    {
        return str_replace(['\\', "'"], ['\\\\', "\\'"], $value);
    }

    /**
     * @return array{nonce: string, user_id: string}|null
     */
    private function readState(string $state): ?array
    {
        $padded = strtr($state, '-_', '+/');
        $pad = strlen($padded) % 4;
        if ($pad > 0) {
            $padded .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode($padded, true);
        if (! is_string($decoded) || $decoded === '') {
            return null;
        }

        try {
            $parsed = json_decode($decoded, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }

        if (! is_array($parsed)) {
            return null;
        }

        $nonce = (string) ($parsed['n'] ?? '');
        $expiresAt = (int) ($parsed['e'] ?? 0);
        $userId = (string) ($parsed['u'] ?? '');
        $sig = (string) ($parsed['s'] ?? '');
        if ($nonce === '' || $expiresAt < 1 || $userId === '' || $sig === '') {
            return null;
        }
        if (now()->getTimestamp() > $expiresAt) {
            return null;
        }

        $expected = hash_hmac('sha256', $nonce.'|'.$expiresAt.'|'.$userId, (string) config('app.key'));
        if (! hash_equals($expected, $sig)) {
            return null;
        }

        return ['nonce' => $nonce, 'user_id' => $userId];
    }

    private function oauthCacheKey(string $nonce): string
    {
        return 'google-drive-oauth:'.$nonce;
    }

    private function http(): PendingRequest
    {
        return Http::connectTimeout(10)->timeout(120)->acceptJson();
    }

    private function driveHttp(string $accessToken): PendingRequest
    {
        return $this->http()->withToken($accessToken);
    }
}
