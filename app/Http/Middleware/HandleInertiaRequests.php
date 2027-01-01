<?php

namespace App\Http\Middleware;

use App\Models\AthleteDocument;
use App\Models\Club;
use App\Models\RegistrationApplication;
use App\Models\WarehouseProduct;
use App\Services\Backup\ClubBackupProgress;
use App\Services\Backup\GoogleDriveBackupService;
use App\Services\Backup\PlatformBackupRun;
use App\Services\Platform\PlatformChatService;
use App\Services\Platform\PlatformConfigService;
use App\Support\FamilyRoleAccess;
use App\Support\Navigation;
use App\Support\PlatformChatAccess;
use App\Support\Roles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $club = $request->attributes->get('currentClub') ?? $user?->activeClub;
        $platformConfigService = app(PlatformConfigService::class);
        $platformConfig = $user ? $platformConfigService->get() : [];
        $clubModules = $club
            ? $platformConfigService->modulesForClub($club->id)
            : array_column(Navigation::academyModules(), 'id');
        $enabledModules = $user
            ? $user->allowedModulesInClub($clubModules, $club)
            : $clubModules;
        $navRole = $user && ! $user->is_platform_admin
            ? $user->roleInClub($club)
            : null;
        if (in_array($navRole, [Roles::PARENT, Roles::ATHLETE], true)) {
            $enabledModules = FamilyRoleAccess::filterModulesForFamily($enabledModules);
            $enabledModules = array_values(array_diff($enabledModules, ['dashboard']));
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_platform_admin' => (bool) $user->is_platform_admin,
                    'active_club_id' => $user->active_club_id,
                    'role' => $user->is_platform_admin
                        ? Roles::PLATFORM_ADMIN
                        : $user->roleInClub($club),
                    'role_label' => Roles::label(
                        $user->is_platform_admin
                            ? Roles::PLATFORM_ADMIN
                            : $user->roleInClub($club)
                    ),
                    'permissions' => $user->is_platform_admin
                        ? $clubModules
                        : $user->permissionsInClub($club),
                ] : null,
                'impersonating' => (bool) $request->session()->get('impersonator_id'),
            ],
            'currentClub' => $club ? [
                'id' => $club->id,
                'name' => $club->name,
                'slug' => $club->slug,
                'logo_url' => $club->logo_path
                    ? Storage::disk('public')->url($club->logo_path)
                    : null,
                // Platform Admin → Σύλλογος → Κεφαλίδα ανά σύλλογο (πριν το «Suite»).
                'header_title' => $platformConfigService->headerTitleForClub(
                    $club->id,
                    $club->name,
                ),
            ] : null,
            'navigation' => [
                'items' => Navigation::adminItems($enabledModules, $navRole),
                'groups' => Navigation::adminGroups($enabledModules),
                'modules' => $enabledModules,
            ],
            'clubAlerts' => $club ? [
                'pendingRegistrations' => in_array('athletes', $enabledModules, true)
                    || in_array('settings', $enabledModules, true)
                    ? RegistrationApplication::query()->withoutGlobalScopes()
                        ->where('club_id', $club->id)
                        ->whereIn('status', ['pending', 'new', 'waiting'])
                        ->count()
                    : 0,
                'lowStock' => in_array('warehouse', $enabledModules, true)
                    ? WarehouseProduct::query()->withoutGlobalScopes()
                        ->where('club_id', $club->id)
                        ->whereColumn('stock_qty', '<=', 'low_stock_threshold')
                        ->count()
                    : 0,
                'pendingDocuments' => in_array('athletes', $enabledModules, true)
                    && Roles::canReviewAthleteDocuments((bool) $user?->is_platform_admin, $user?->roleInClub($club))
                    ? AthleteDocument::query()->withoutGlobalScopes()
                        ->where('club_id', $club->id)
                        ->where('status', AthleteDocument::STATUS_PENDING)
                        ->count()
                    : 0,
            ] : [
                'pendingRegistrations' => 0,
                'lowStock' => 0,
                'pendingDocuments' => 0,
            ],
            'platformBranding' => [
                'appName' => $platformConfig['appName'] ?? 'TeamSuite',
                'appearanceTheme' => $user
                    ? $platformConfigService->resolveAppearanceTheme($club?->id)
                    : 'ocean-slate',
                'appLogoUrl' => $platformConfig['appLogoUrl'] ?? null,
                'healthCardTemplatesBySport' => is_array($platformConfig['healthCardTemplatesBySport'] ?? null)
                    ? $platformConfig['healthCardTemplatesBySport']
                    : [],
            ],
            'clubBackupNotice' => app(ClubBackupProgress::class)->noticeFor(
                $club?->id ?? $user?->active_club_id
            ),
            'appVersion' => config('app.teamsuite_version', '3.0.0'),
            'supportChatUnread' => $user && $club && PlatformChatAccess::canUse($user, $club)
                ? app(PlatformChatService::class)->unreadCountForClub($user, $club)
                : 0,
            'platformChatUnread' => $user?->is_platform_admin
                ? app(PlatformChatService::class)->unreadCountForPlatform($user)
                : 0,
            'platformBackupAlert' => $user?->is_platform_admin
                ? $this->platformBackupAlert()
                : null,
            'clubUsageAlert' => $user && $club
                ? $club->usageExpiryWarning()
                : null,
            'clubUsageReadOnly' => $user && $club && ! $user->is_platform_admin
                ? $club->usageReadOnlyNotice()
                : null,
            'platformUsageExpiryAlert' => $user?->is_platform_admin
                ? $this->platformUsageExpiryAlert()
                : null,
            'flash' => [
                'backup_dry_run' => fn () => $request->session()->get('backup_dry_run'),
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'provisioned' => fn () => $request->session()->get('provisioned'),
            ],
        ];
    }

    /**
     * @return array{message: string, href: string}|null
     */
    private function platformBackupAlert(): ?array
    {
        $driveError = app(GoogleDriveBackupService::class)->publicStatus()['lastError'] ?? null;
        if (is_string($driveError) && $driveError !== '') {
            return [
                'message' => 'Google Drive: '.$driveError,
                'href' => route('platform.dashboard').'?tab=backup&item=gdrive',
            ];
        }

        $run = app(PlatformBackupRun::class)->current();
        if (($run['status'] ?? '') === 'failed' && is_string($run['message'] ?? null)) {
            return [
                'message' => $run['message'],
                'href' => route('platform.dashboard').'?tab=backup&item=schedule',
            ];
        }

        return null;
    }

    /**
     * @return array{message: string, href: string}|null
     */
    private function platformUsageExpiryAlert(): ?array
    {
        $today = now()->toDateString();
        $until = now()->addDays(Club::USAGE_EXPIRY_WARNING_DAYS)->toDateString();

        $clubs = Club::query()
            ->whereNotNull('usage_ends_on')
            ->whereDate('usage_ends_on', '>=', $today)
            ->whereDate('usage_ends_on', '<=', $until)
            ->orderBy('usage_ends_on')
            ->orderBy('name')
            ->get(['id', 'name', 'usage_starts_on', 'usage_ends_on'])
            ->filter(fn (Club $club) => $club->usageExpiryWarning() !== null)
            ->values();

        if ($clubs->isEmpty()) {
            return null;
        }

        $labels = $clubs
            ->take(3)
            ->map(fn (Club $club) => $club->name.' ('.$club->usage_ends_on->format('d/m/Y').')')
            ->all();
        $extra = $clubs->count() - count($labels);
        $message = 'Η περίοδος χρήσης λήγει σύντομα για: '.implode(', ', $labels);
        if ($extra > 0) {
            $message .= ' και '.$extra.' ακόμη';
        }
        $message .= '.';

        return [
            'message' => $message,
            'href' => route('platform.clubs.index'),
        ];
    }
}
