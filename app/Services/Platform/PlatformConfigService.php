<?php

namespace App\Services\Platform;

use App\Models\PlatformSetting;
use App\Support\FamilyAccessLock;
use App\Support\Navigation;

class PlatformConfigService
{
    public const CONFIG_KEY = 'platform_config';

    /**
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        $modules = array_column(Navigation::academyModules(), 'id');

        return [
            'appName' => 'TeamSuite',
            'appLogoUrl' => null,
            'appearanceTheme' => 'ocean-slate',
            'appearanceThemeByClub' => [],
            'clubHeaderTitles' => [],
            'clubAppLogos' => [],
            'financeTabs' => array_column($this->financeTabsCatalog(), 'id'),
            // When false (default), users with «μόνο δικές μου» do not see athlete subscription payments in Οικονομικά.
            'ownFinanceIncludeAthleteSubscriptions' => false,
            'academyModulesByClub' => [],
            'defaultAcademyModules' => $modules,
            'clubRolePermissions' => $this->defaultRolePermissions(),
            'familyAccessLocks' => [],
            'incomeCategories' => $this->defaultIncomeCategories(),
            'expenseCategories' => $this->defaultExpenseCategories(),
            'incomeDescriptions' => $this->defaultIncomeDescriptions(),
            'expenseDescriptions' => $this->defaultExpenseDescriptions(),
            'seasons' => ['2025-2026', '2026-2027'],
            'healthCardTemplatesBySport' => [],
            'hostingBilling' => [
                'provider' => 'hetzner',
                'monthly_estimate_eur' => 7.5,
                'prepaid_balance_eur' => null,
                'low_balance_threshold_eur' => 15,
                'notify_email' => null,
                'hetzner_api_token' => '',
                'notes' => 'CX23 ≈ €6–8/μήνα + domain. Δεν χρειάζεται επιπλέον υπηρεσία για να τρέχει η εφαρμογή.',
                'last_topup_at' => null,
                'last_notified_at' => null,
            ],
            'backupSchedules' => $this->defaultBackupSchedules(),
            'googleDriveBackup' => $this->defaultGoogleDriveBackup(),
            'backupRun' => $this->defaultBackupRun(),
        ];
    }

    /**
     * @return array{status: string, startedAt: ?string, finishedAt: ?string, clubCount: int, driveUploaded: int, driveRequired: bool, error: ?string}
     */
    public function defaultBackupRun(): array
    {
        return [
            'status' => 'idle',
            'startedAt' => null,
            'finishedAt' => null,
            'clubCount' => 0,
            'driveUploaded' => 0,
            'driveRequired' => false,
            'error' => null,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $stored
     * @return array{status: string, startedAt: ?string, finishedAt: ?string, clubCount: int, driveUploaded: int, driveRequired: bool, error: ?string}
     */
    public function sanitizeBackupRun(?array $stored): array
    {
        $base = $this->defaultBackupRun();
        if (! is_array($stored)) {
            return $base;
        }

        $status = in_array($stored['status'] ?? '', ['idle', 'running', 'completed', 'failed'], true)
            ? (string) $stored['status']
            : 'idle';
        $error = isset($stored['error']) && is_string($stored['error']) && trim($stored['error']) !== ''
            ? $stored['error']
            : null;

        return [
            'status' => $status,
            'startedAt' => isset($stored['startedAt']) && is_string($stored['startedAt']) ? $stored['startedAt'] : null,
            'finishedAt' => isset($stored['finishedAt']) && is_string($stored['finishedAt']) ? $stored['finishedAt'] : null,
            'clubCount' => max(0, (int) ($stored['clubCount'] ?? 0)),
            'driveUploaded' => max(0, (int) ($stored['driveUploaded'] ?? 0)),
            'driveRequired' => (bool) ($stored['driveRequired'] ?? false),
            'error' => $error,
        ];
    }

    /**
     * @return array{enabled: bool, frequency: string, timeLocal: string, dayOfWeek: int, dayOfMonth: int, mode: string, keepLocal: bool, keepDrive: bool, lastRunAt: ?string}
     */
    public function defaultBackupScheduleRule(array $overrides = []): array
    {
        return array_merge([
            'enabled' => false,
            'frequency' => 'daily',
            'timeLocal' => '02:00',
            'dayOfWeek' => 1,
            'dayOfMonth' => 1,
            'mode' => 'download',
            'keepLocal' => true,
            'keepDrive' => false,
            'lastRunAt' => null,
        ], $overrides);
    }

    /**
     * @return array{fullApp: array<string, mixed>, perClub: array<string, mixed>, clubIds: list<string>, retentionDays: int, lastRetentionOn: ?string}
     */
    public function defaultBackupSchedules(): array
    {
        return [
            'fullApp' => $this->defaultBackupScheduleRule(['mode' => 'download', 'keepLocal' => true, 'keepDrive' => false]),
            'perClub' => $this->defaultBackupScheduleRule(['mode' => 'cloud', 'enabled' => true, 'keepLocal' => true, 'keepDrive' => true]),
            'clubIds' => [],
            'retentionDays' => 30,
            'lastRetentionOn' => null,
        ];
    }

    /**
     * @return array{
     *     enabled: bool,
     *     connected: bool,
     *     email: string,
     *     rootFolderId: string,
     *     rootFolderName: string,
     *     excludeClubIds: list<string>,
     *     lastUploadAt: ?string,
     *     lastError: ?string,
     *     lastClubs: list<string>,
     *     refreshTokenEnc: string
     * }
     */
    public function defaultGoogleDriveBackup(): array
    {
        return [
            'enabled' => false,
            'connected' => false,
            'email' => '',
            'rootFolderId' => '',
            'rootFolderName' => 'TeamSuite-Backups',
            'excludeClubIds' => [],
            'lastUploadAt' => null,
            'lastError' => null,
            'lastClubs' => [],
            'refreshTokenEnc' => '',
        ];
    }

    /**
     * @param  array<string, mixed>|null  $stored
     * @return array{fullApp: array<string, mixed>, perClub: array<string, mixed>, clubIds: list<string>, retentionDays: int, lastRetentionOn: ?string}
     */
    public function sanitizeBackupSchedules(?array $stored): array
    {
        $base = $this->defaultBackupSchedules();
        if (! is_array($stored)) {
            return $base;
        }

        foreach (['fullApp', 'perClub'] as $key) {
            if (! is_array($stored[$key] ?? null)) {
                continue;
            }
            $rule = $stored[$key];
            $frequency = in_array($rule['frequency'] ?? '', ['daily', 'weekly', 'monthly'], true)
                ? $rule['frequency']
                : $base[$key]['frequency'];
            $mode = in_array($rule['mode'] ?? '', ['download', 'cloud', 'both', 'drive'], true)
                ? $rule['mode']
                : $base[$key]['mode'];
            $keepLocal = array_key_exists('keepLocal', $rule)
                ? (bool) $rule['keepLocal']
                : $mode !== 'drive';
            $keepDrive = array_key_exists('keepDrive', $rule)
                ? (bool) $rule['keepDrive']
                : in_array($mode, ['cloud', 'both', 'drive'], true);
            if (! $keepLocal && ! $keepDrive) {
                $keepLocal = true;
            }
            $mode = $keepLocal && $keepDrive ? 'both' : ($keepDrive ? 'drive' : 'download');
            $base[$key] = [
                'enabled' => (bool) ($rule['enabled'] ?? false),
                'frequency' => $frequency,
                'timeLocal' => is_string($rule['timeLocal'] ?? null) && preg_match('/^\d{2}:\d{2}$/', $rule['timeLocal'])
                    ? $rule['timeLocal']
                    : $base[$key]['timeLocal'],
                'dayOfWeek' => max(0, min(6, (int) ($rule['dayOfWeek'] ?? $base[$key]['dayOfWeek']))),
                'dayOfMonth' => max(1, min(28, (int) ($rule['dayOfMonth'] ?? $base[$key]['dayOfMonth']))),
                'mode' => $mode,
                'keepLocal' => $keepLocal,
                'keepDrive' => $keepDrive,
                'lastRunAt' => isset($rule['lastRunAt']) && is_string($rule['lastRunAt']) ? $rule['lastRunAt'] : null,
            ];
        }

        $retentionDays = (int) ($stored['retentionDays'] ?? $base['retentionDays']);
        $base['retentionDays'] = max(1, min(3650, $retentionDays > 0 ? $retentionDays : $base['retentionDays']));
        $base['lastRetentionOn'] = isset($stored['lastRetentionOn']) && is_string($stored['lastRetentionOn']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $stored['lastRetentionOn'])
            ? $stored['lastRetentionOn']
            : null;

        $clubIds = [];
        if (is_array($stored['clubIds'] ?? null)) {
            foreach ($stored['clubIds'] as $id) {
                if (is_string($id) && $id !== '') {
                    $clubIds[] = $id;
                }
            }
        }
        $base['clubIds'] = array_values(array_unique($clubIds));

        return $base;
    }

    /**
     * @param  array<string, mixed>|null  $stored
     * @return array{
     *     enabled: bool,
     *     connected: bool,
     *     email: string,
     *     rootFolderId: string,
     *     rootFolderName: string,
     *     excludeClubIds: list<string>,
     *     lastUploadAt: ?string,
     *     lastError: ?string,
     *     lastClubs: list<string>,
     *     refreshTokenEnc: string
     * }
     */
    public function sanitizeGoogleDriveBackup(?array $stored): array
    {
        $base = $this->defaultGoogleDriveBackup();
        if (! is_array($stored)) {
            return $base;
        }

        $exclude = $this->sanitizeDriveIdList($stored['excludeClubIds'] ?? null);
        $lastClubs = $this->sanitizeDriveIdList($stored['lastClubs'] ?? null);
        $refreshTokenEnc = is_string($stored['refreshTokenEnc'] ?? null) ? trim($stored['refreshTokenEnc']) : '';
        $rootFolderName = is_string($stored['rootFolderName'] ?? null) ? trim($stored['rootFolderName']) : '';
        $lastError = isset($stored['lastError']) && is_string($stored['lastError']) && trim($stored['lastError']) !== ''
            ? $stored['lastError']
            : null;

        return [
            'enabled' => (bool) ($stored['enabled'] ?? false),
            'connected' => $refreshTokenEnc !== '',
            'email' => is_string($stored['email'] ?? null) ? trim($stored['email']) : '',
            'rootFolderId' => is_string($stored['rootFolderId'] ?? null) ? trim($stored['rootFolderId']) : '',
            'rootFolderName' => $rootFolderName !== '' ? $rootFolderName : $base['rootFolderName'],
            'excludeClubIds' => $exclude,
            'lastUploadAt' => isset($stored['lastUploadAt']) && is_string($stored['lastUploadAt'])
                ? $stored['lastUploadAt']
                : null,
            'lastError' => $lastError,
            'lastClubs' => $lastClubs,
            'refreshTokenEnc' => $refreshTokenEnc,
        ];
    }

    /**
     * @return list<string>
     */
    private function sanitizeDriveIdList(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $ids = [];
        foreach ($values as $id) {
            if (is_string($id) && $id !== '') {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return array<string, mixed>
     */
    public function get(): array
    {
        $row = PlatformSetting::query()->where('key', self::CONFIG_KEY)->first();
        $stored = is_array($row?->value) ? $row->value : [];
        $config = array_replace_recursive($this->defaults(), $stored);
        $config['appearanceTheme'] = $this->normalizeAppearanceTheme(
            is_string($config['appearanceTheme'] ?? null) ? $config['appearanceTheme'] : null
        );

        if (is_array($config['appearanceThemeByClub'] ?? null)) {
            $normalizedByClub = [];
            foreach ($config['appearanceThemeByClub'] as $clubId => $theme) {
                if (! is_string($clubId) || $clubId === '' || ! is_string($theme) || $theme === '') {
                    continue;
                }
                $normalizedByClub[$clubId] = $this->normalizeAppearanceTheme($theme);
            }
            $config['appearanceThemeByClub'] = $normalizedByClub;
        }

        // List merges must replace whole arrays — array_replace_recursive keeps leftover indexes
        // (e.g. unchecking "settings" for coaches would otherwise leave the default entry).
        $config['clubRolePermissions'] = $this->mergeRolePermissions(
            $this->defaultRolePermissions(),
            is_array($stored['clubRolePermissions'] ?? null) ? $stored['clubRolePermissions'] : [],
        );
        $config['clubRolePermissions']['coach'] = $this->upgradeLegacyCoachPermissions(
            $config['clubRolePermissions']['coach'] ?? [],
        );

        // Categories/descriptions: stored lists replace defaults per key so platform
        // admin deletions persist (same leftover-index problem as clubRolePermissions).
        $config['incomeCategories'] = array_key_exists('incomeCategories', $stored) && is_array($stored['incomeCategories'])
            ? $this->sanitizeStringList($stored['incomeCategories'])
            : $this->defaultIncomeCategories();
        $config['expenseCategories'] = array_key_exists('expenseCategories', $stored) && is_array($stored['expenseCategories'])
            ? $this->sanitizeStringList($stored['expenseCategories'])
            : $this->defaultExpenseCategories();
        $config['incomeDescriptions'] = $this->mergeDescriptionMaps(
            $this->defaultIncomeDescriptions(),
            is_array($stored['incomeDescriptions'] ?? null) ? $stored['incomeDescriptions'] : [],
        );
        $config['expenseDescriptions'] = $this->mergeDescriptionMaps(
            $this->defaultExpenseDescriptions(),
            is_array($stored['expenseDescriptions'] ?? null) ? $stored['expenseDescriptions'] : [],
        );

        $config['familyAccessLocks'] = FamilyAccessLock::sanitize(
            is_array($stored['familyAccessLocks'] ?? null) ? $stored['familyAccessLocks'] : [],
        );

        $config['backupSchedules'] = $this->sanitizeBackupSchedules(
            is_array($stored['backupSchedules'] ?? null) ? $stored['backupSchedules'] : null,
        );
        $config['googleDriveBackup'] = $this->sanitizeGoogleDriveBackup(
            is_array($stored['googleDriveBackup'] ?? null) ? $stored['googleDriveBackup'] : null,
        );
        $config['backupRun'] = $this->sanitizeBackupRun(
            is_array($stored['backupRun'] ?? null) ? $stored['backupRun'] : null,
        );

        return $config;
    }

    /**
     * @param  array<string, mixed>  $patch
     * @return array<string, mixed>
     */
    public function update(array $patch): array
    {
        $current = $this->get();
        $next = array_replace_recursive($current, $patch);

        if (isset($patch['financeTabs']) && is_array($patch['financeTabs'])) {
            $allowed = array_column($this->financeTabsCatalog(), 'id');
            $next['financeTabs'] = array_values(array_intersect($patch['financeTabs'], $allowed)) ?: $allowed;
        }

        if (array_key_exists('ownFinanceIncludeAthleteSubscriptions', $patch)) {
            $next['ownFinanceIncludeAthleteSubscriptions'] = filter_var(
                $patch['ownFinanceIncludeAthleteSubscriptions'],
                FILTER_VALIDATE_BOOLEAN,
            );
        }

        if (isset($patch['defaultAcademyModules']) && is_array($patch['defaultAcademyModules'])) {
            $allowed = array_column(Navigation::academyModules(), 'id');
            $next['defaultAcademyModules'] = array_values(array_intersect($patch['defaultAcademyModules'], $allowed)) ?: $allowed;
        }

        if (isset($patch['academyModulesByClub']) && is_array($patch['academyModulesByClub'])) {
            $allowed = array_column(Navigation::academyModules(), 'id');
            $byClub = [];
            foreach ($patch['academyModulesByClub'] as $clubId => $modules) {
                if (! is_string($clubId) || $clubId === '' || ! is_array($modules)) {
                    continue;
                }
                $byClub[$clubId] = array_values(array_intersect($modules, $allowed)) ?: $allowed;
            }
            $next['academyModulesByClub'] = $byClub;
        }

        if (isset($patch['clubRolePermissions']) && is_array($patch['clubRolePermissions'])) {
            $next['clubRolePermissions'] = $this->mergeRolePermissions(
                is_array($current['clubRolePermissions'] ?? null)
                    ? $current['clubRolePermissions']
                    : $this->defaultRolePermissions(),
                $patch['clubRolePermissions'],
            );
        }

        if (isset($patch['incomeCategories']) && is_array($patch['incomeCategories'])) {
            $next['incomeCategories'] = $this->sanitizeStringList($patch['incomeCategories']);
        }

        if (isset($patch['expenseCategories']) && is_array($patch['expenseCategories'])) {
            $next['expenseCategories'] = $this->sanitizeStringList($patch['expenseCategories']);
        }

        if (isset($patch['incomeDescriptions']) && is_array($patch['incomeDescriptions'])) {
            $next['incomeDescriptions'] = $this->mergeDescriptionMaps(
                is_array($current['incomeDescriptions'] ?? null)
                    ? $current['incomeDescriptions']
                    : $this->defaultIncomeDescriptions(),
                $patch['incomeDescriptions'],
            );
        }

        if (isset($patch['expenseDescriptions']) && is_array($patch['expenseDescriptions'])) {
            $next['expenseDescriptions'] = $this->mergeDescriptionMaps(
                is_array($current['expenseDescriptions'] ?? null)
                    ? $current['expenseDescriptions']
                    : $this->defaultExpenseDescriptions(),
                $patch['expenseDescriptions'],
            );
        }

        if (isset($patch['seasons']) && is_array($patch['seasons'])) {
            $next['seasons'] = array_values(array_filter(array_map(
                fn ($s) => is_string($s) ? trim($s) : '',
                $patch['seasons'],
            )));
        }

        if (array_key_exists('familyAccessLocks', $patch)) {
            $next['familyAccessLocks'] = FamilyAccessLock::sanitizeForExistingClubs(
                is_array($patch['familyAccessLocks']) ? $patch['familyAccessLocks'] : [],
            );
        }

        if (array_key_exists('clubHeaderTitles', $patch) && is_array($patch['clubHeaderTitles'])) {
            $titles = [];
            foreach ($patch['clubHeaderTitles'] as $clubId => $title) {
                if (! is_string($clubId) || $clubId === '') {
                    continue;
                }
                $trimmed = is_string($title) ? trim($title) : '';
                if ($trimmed !== '') {
                    $titles[$clubId] = $trimmed;
                }
            }
            $next['clubHeaderTitles'] = $titles;
        }

        if (array_key_exists('backupSchedules', $patch)) {
            $next['backupSchedules'] = $this->sanitizeBackupSchedules(
                is_array($patch['backupSchedules']) ? $patch['backupSchedules'] : null,
            );
        }

        if (array_key_exists('googleDriveBackup', $patch)) {
            $drivePatch = is_array($patch['googleDriveBackup']) ? $patch['googleDriveBackup'] : [];
            unset($drivePatch['connected']);
            $mergedDrive = array_replace(
                is_array($current['googleDriveBackup'] ?? null) ? $current['googleDriveBackup'] : [],
                $drivePatch,
            );
            $next['googleDriveBackup'] = $this->sanitizeGoogleDriveBackup($mergedDrive);
        }

        if (array_key_exists('backupRun', $patch)) {
            $next['backupRun'] = $this->sanitizeBackupRun(
                is_array($patch['backupRun']) ? $patch['backupRun'] : null,
            );
        }

        PlatformSetting::query()->updateOrCreate(
            ['key' => self::CONFIG_KEY],
            ['value' => $next],
        );

        return $next;
    }

    public function headerTitleForClub(?string $clubId, ?string $fallbackName = null): string
    {
        $config = $this->get();
        $custom = '';
        if ($clubId && is_array($config['clubHeaderTitles'] ?? null)) {
            $custom = trim((string) ($config['clubHeaderTitles'][$clubId] ?? ''));
        }

        if ($custom !== '') {
            return $custom;
        }

        $fromClub = trim((string) ($fallbackName ?? ''));
        if ($fromClub !== '') {
            return $fromClub;
        }

        $appName = trim((string) ($config['appName'] ?? 'TeamSuite'));
        $stripped = trim((string) preg_replace('/\s*Suite$/iu', '', $appName));

        return $stripped !== '' ? $stripped : 'TeamSuite';
    }

    /**
     * @return list<string>
     */
    public function modulesForClub(?string $clubId): array
    {
        $config = $this->get();
        if ($clubId && isset($config['academyModulesByClub'][$clubId]) && is_array($config['academyModulesByClub'][$clubId])) {
            return $config['academyModulesByClub'][$clubId];
        }

        return $config['defaultAcademyModules'] ?? array_column(Navigation::academyModules(), 'id');
    }

    /**
     * @return list<array{id: string, label: string}>
     */
    public function financeTabsCatalog(): array
    {
        return [
            ['id' => 'analysis', 'label' => 'Ανάλυση'],
            ['id' => 'revenues', 'label' => 'Έσοδα'],
            ['id' => 'expenses', 'label' => 'Έξοδα'],
            ['id' => 'accounts', 'label' => 'Ταμεία'],
            ['id' => 'balance', 'label' => 'Ισοζύγιο'],
            ['id' => 'budget', 'label' => 'Προϋπολογισμός'],
            ['id' => 'reports', 'label' => 'Αναφορές'],
        ];
    }

    /**
     * @return list<array{id: string, label: string}>
     */
    public function appearanceThemes(): array
    {
        return [
            ['id' => 'ocean-slate', 'label' => 'Ocean Slate'],
            ['id' => 'aegean-light', 'label' => 'Aegean Light'],
            ['id' => 'harbor-navy', 'label' => 'Harbor Navy'],
            ['id' => 'night-pitch', 'label' => 'Night Pitch'],
        ];
    }

    /**
     * @return list<string>
     */
    public function appearanceThemeIds(): array
    {
        return array_column($this->appearanceThemes(), 'id');
    }

    public function resolveAppearanceTheme(?string $clubId = null): string
    {
        $config = $this->get();
        $byClub = is_string($clubId)
            ? ($config['appearanceThemeByClub'][$clubId] ?? null)
            : null;

        if (is_string($byClub) && $byClub !== '') {
            return $this->normalizeAppearanceTheme($byClub);
        }

        return $this->normalizeAppearanceTheme(
            is_string($config['appearanceTheme'] ?? null) ? $config['appearanceTheme'] : null
        );
    }

    public function normalizeAppearanceTheme(?string $theme): string
    {
        $legacy = [
            'ivory-club' => 'ocean-slate',
            'light-blue' => 'ocean-slate',
            'light-cyan' => 'ocean-slate',
            'aegean-navy' => 'harbor-navy',
            'graphite-ember' => 'harbor-navy',
            'light-orange' => 'harbor-navy',
            'light-gold' => 'harbor-navy',
            'dark-orange' => 'night-pitch',
            'dark-blue' => 'night-pitch',
            'dark-cyan' => 'night-pitch',
            'dark-gold' => 'night-pitch',
        ];

        $normalized = $legacy[$theme] ?? ($theme ?: 'ocean-slate');

        return in_array($normalized, $this->appearanceThemeIds(), true)
            ? $normalized
            : 'ocean-slate';
    }

    /**
     * @return array<string, list<string>>
     */
    public function defaultRolePermissions(): array
    {
        $all = array_column(Navigation::academyModules(), 'id');

        return [
            'admin' => $all,
            'doctor' => ['dashboard', 'athletes'],
            'secretariat' => array_values(array_diff($all, [])),
            'coach' => [
                'dashboard', 'calendar', 'athletes', 'classes', 'trainings',
                'matches', 'schedule', 'attendance', 'announcements', 'photos',
            ],
            'staff' => ['dashboard', 'calendar'],
            'athlete' => ['dashboard', 'schedule', 'attendance', 'fees', 'announcements', 'settings'],
            // Γονείς: συνδρομές παιδιών + προβολή ανακοινώσεων (χωρίς Επισκόπηση συλλόγου).
            'parent' => ['fees', 'announcements', 'settings'],
        ];
    }

    /**
     * Clubs that still store the previous coach defaults follow the coach menu.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function upgradeLegacyCoachPermissions(array $permissions): array
    {
        $legacy = [
            'dashboard', 'calendar', 'athletes', 'classes', 'trainings',
            'matches', 'schedule', 'attendance', 'announcements', 'settings',
        ];

        if ($permissions !== $legacy) {
            return $permissions;
        }

        return $this->defaultRolePermissions()['coach'];
    }

    /**
     * Replace whole permission lists per role (do not recursively merge numeric indexes).
     *
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $override
     * @return array<string, list<string>>
     */
    public function mergeRolePermissions(array $base, array $override): array
    {
        $allowed = array_column(Navigation::academyModules(), 'id');
        $merged = [];

        foreach ($base as $role => $modules) {
            if (! is_string($role) || $role === '') {
                continue;
            }
            $merged[$role] = $this->sanitizeModuleList($modules, $allowed);
        }

        foreach ($override as $role => $modules) {
            if (! is_string($role) || $role === '' || ! is_array($modules)) {
                continue;
            }
            $merged[$role] = $this->sanitizeModuleList($modules, $allowed);
        }

        return $merged;
    }

    /**
     * @param  list<string>  $allowed
     * @return list<string>
     */
    private function sanitizeModuleList(mixed $modules, array $allowed): array
    {
        if (! is_array($modules)) {
            return [];
        }

        return array_values(array_unique(array_intersect(
            array_values(array_filter($modules, 'is_string')),
            $allowed,
        )));
    }

    /**
     * @return list<string>
     */
    public function defaultIncomeCategories(): array
    {
        // Ίδιο με TeamSuite `INCOME_SUBCATEGORIES` (χωρίς ΣΥΝΔΡΟΜΕΣ — αυτές είναι συστημικές).
        return [
            'ΕΙΣΙΤΗΡΙΑ ΑΓΩΝΩΝ',
            'ΕΙΣΙΤΗΡΙΑ ΕΚΔΗΛΩΣΕΩΝ',
            'ΕΚΔΗΛΩΣΕΙΣ',
            'ΧΟΡΗΓΙΕΣ',
            'ΕΠΙΧΟΡΗΓΗΣΕΙΣ',
            'ΔΩΡΕΕΣ',
            'ΠΑΡΟΧΕΣ',
            'ΕΝΟΙΚΙΑΣΗ ΓΗΠΕΔΟΥ',
            'ΚΑΝΤΙΝΑ / ΚΥΛΙΚΕΙΟ',
            'ΠΩΛΗΣΕΙΣ ΕΙΔΩΝ',
            'ΔΙΑΦΗΜΙΣΕΙΣ / ΠΙΝΑΚΙΔΕΣ',
            'ΛΟΙΠΑ ΕΣΟΔΑ',
        ];
    }

    /**
     * @return list<string>
     */
    public function defaultExpenseCategories(): array
    {
        // Ίδιο με TeamSuite `EXPENSE_SUBCATEGORIES`.
        return [
            'ΑΓΩΝΕΣ',
            'ΕΓΚΑΤΑΣΤΑΣΗ',
            'ΑΘΛΗΤΕΣ',
            'ΠΡΟΠΟΝΗΤΕΣ / ΓΥΜΝΑΣΤΕΣ',
            'ΠΡΟΣΩΠΙΚΟ',
            'ΙΑΤΡΙΚΑ',
            'ΕΞΟΠΛΙΣΜΟΣ / ΥΛΙΚΑ',
            'ΜΕΤΑΚΙΝΗΣΕΙΣ',
            'ΑΣΦΑΛΙΣΤΡΑ / ΤΕΛΗ ΕΓΓΡΑΦΩΝ',
            'ΔΙΟΙΚΗΤΙΚΑ',
            'ΕΚΔΗΛΩΣΕΙΣ',
            'MARKETING',
            'ΛΟΙΠΑ ΕΞΟΔΑ',
        ];
    }

    /**
     * Υποκατηγορίες εσόδων — parity με TeamSuite `DEFAULT_INCOME_DESCRIPTIONS`.
     *
     * @return array<string, list<string>>
     */
    public function defaultIncomeDescriptions(): array
    {
        return [
            'ΕΙΣΙΤΗΡΙΑ ΑΓΩΝΩΝ' => [
                'ΕΙΣΙΤΗΡΙΟ ΕΝΗΛΙΚΩΝ',
                'ΕΙΣΙΤΗΡΙΟ ΠΑΙΔΙΩΝ',
                'ΕΠΟΧΙΑΚΗ ΚΑΡΤΑ',
                'ΕΙΣΙΤΗΡΙΟ ΔΙΑΡΚΕΙΑΣ',
            ],
            'ΕΙΣΙΤΗΡΙΑ ΕΚΔΗΛΩΣΕΩΝ' => ['ΕΙΣΙΤΗΡΙΟ', 'VIP', 'ΠΡΟΣΚΛΗΣΗ ΜΕ ΑΝΤΙΤΙΜΟ'],
            'ΕΚΔΗΛΩΣΕΙΣ' => ['ΔΕΙΠΝΟ', 'ΜΠΑΡΜΠΕΚΙΟΥ', 'ΛΟΤΑΡΙΑ', 'ΑΦΙΕΡΩΜΑ'],
            'ΧΟΡΗΓΙΕΣ' => ['ΧΡΗΜΑΤΙΚΗ', 'ΣΕ ΕΙΔΟΣ', 'ΤΙΤΛΟΣ ΧΟΡΗΓΟΥ'],
            'ΕΠΙΧΟΡΗΓΗΣΕΙΣ' => ['ΔΗΜΟΣ', 'ΓΓΑ', 'ΕΝΩΣΗ / ΟΜΟΣΠΟΝΔΙΑ', 'ΑΛΛΗ ΕΠΙΧΟΡΗΓΗΣΗ'],
            'ΔΩΡΕΕΣ' => ['ΧΡΗΜΑΤΙΚΗ ΔΩΡΕΑ', 'ΔΩΡΕΑ ΣΕ ΕΙΔΟΣ'],
            'ΠΑΡΟΧΕΣ' => [
                'ΠΑΡΟΧΗ ΥΠΗΡΕΣΙΑΣ',
                'ΕΚΜΙΣΘΩΣΗ ΧΩΡΟΥ',
                'ΕΚΠΑΙΔΕΥΤΙΚΟ ΠΡΟΓΡΑΜΜΑ',
                'ΑΤΟΜΙΚΕΣ ΠΡΟΠΟΝΗΣΕΙΣ',
                'ΠΡΟΓΡΑΜΜΑ ΕΝΔΥΝΑΜΩΣΗΣ',
                'CAMPS / CLINICS',
                'ΣΕΜΙΝΑΡΙΑ',
                'ΑΛΛΗ ΠΑΡΟΧΗ',
            ],
            'ΕΝΟΙΚΙΑΣΗ ΓΗΠΕΔΟΥ' => ['ΕΝΟΙΚΙΑΣΗ ΓΗΠΕΔΟΥ', 'ΕΚΜΙΣΘΩΣΗ ΧΩΡΟΥ'],
            'ΚΑΝΤΙΝΑ / ΚΥΛΙΚΕΙΟ' => ['ΠΩΛΗΣΕΙΣ ΗΜΕΡΑΣ', 'ΕΚΔΗΛΩΣΗ'],
            'ΠΩΛΗΣΕΙΣ ΕΙΔΩΝ' => ['ΣΤΟΛΕΣ', 'ΜΠΑΛΕΣ', 'ΑΞΕΣΟΥΑΡ', 'ΑΛΛΑ ΕΙΔΗ'],
            'ΔΙΑΦΗΜΙΣΕΙΣ / ΠΙΝΑΚΙΔΕΣ' => ['ΠΙΝΑΚΙΔΑ ΓΗΠΕΔΟΥ', 'ΦΑΝΕΛΑ', 'ΕΝΤΥΠΟ / SITE'],
            'ΛΟΙΠΑ ΕΣΟΔΑ' => ['ΕΠΙΣΤΡΟΦΗ ΧΡΗΜΑΤΩΝ', 'ΤΟΚΟΙ', 'ΑΛΛΟ'],
            // Συστημική κατηγορία συνδρομών (όπως TeamSuite ATHLETE_INCOME_DESCRIPTIONS).
            'ΣΥΝΔΡΟΜΕΣ ΑΘΛΗΤΩΝ' => [
                'ΕΓΓΡΑΦΗ',
                'ΜΗΝΙΑΙΑ ΣΥΝΔΡΟΜΗ',
                'ΕΤΗΣΙΑ ΣΥΝΔΡΟΜΗ',
                'ΚΑΡΤΑ ΔΙΑΡΚΕΙΑΣ',
            ],
        ];
    }

    /**
     * Υποκατηγορίες εξόδων — parity με TeamSuite `DEFAULT_EXPENSE_DESCRIPTIONS`.
     *
     * @return array<string, list<string>>
     */
    public function defaultExpenseDescriptions(): array
    {
        return [
            'ΑΓΩΝΕΣ' => [
                'ΔΙΑΙΤΗΣΙΑ',
                'ΚΡΙΤΕΣ',
                'ΟΔΟΙΠΟΡΙΚΑ',
                'ΜΕΤΑΚΙΝΗΣΗ',
                'ΔΙΑΜΟΝΗ',
                'ΔΙΑΤΡΟΦΗ',
                'ΙΑΤΡΟΣ',
                'ΚΟΜΙΣΑΡΙΟΣ',
                'ΠΑΡΑΤΗΡΗΤΗΣ',
                'VIDEO OBSERVER',
                'ΑΛΛΟ ΕΞΟΔΟ ΑΓΩΝΑ',
            ],
            'ΕΓΚΑΤΑΣΤΑΣΗ' => [
                'ΕΝΟΙΚΙΟ ΓΗΠΕΔΟΥ',
                'ΗΛΕΚΤΡΙΚΟ ΡΕΥΜΑ',
                'ΝΕΡΟ',
                'ΣΥΝΤΗΡΗΣΗ',
                'ΘΕΡΜΑΝΣΗ',
                'ΤΗΛΕΦΩΝΙΑ',
            ],
            'ΑΘΛΗΤΕΣ' => [
                "AGENT'S FEE",
                'ΑΣΦΑΛΙΣΤΙΚΕΣ ΕΙΣΦΟΡΕΣ',
                'ΕΝΟΙΚΙΟ ΑΥΤΟΚΙΝΗΤΟΥ',
                'ΕΝΟΙΚΙΟ ΣΠΙΤΙΟΥ',
                'ΜΗΝΙΑΙΟΣ ΜΙΣΘΟΣ',
                'ΔΙΑΤΡΟΦΗ',
            ],
            'ΠΡΟΠΟΝΗΤΕΣ / ΓΥΜΝΑΣΤΕΣ' => [
                'ΜΗΝΙΑΙΟΣ ΜΙΣΘΟΣ',
                'ΗΜΕΡΟΜΙΣΘΙΟ',
                'ΑΣΦΑΛΙΣΤΙΚΕΣ ΕΙΣΦΟΡΕΣ',
                'ΜΕΤΑΚΙΝΗΣΗ',
                'ΕΝΟΙΚΙΟ ΑΥΤΟΚΙΝΗΤΟΥ',
                'ΕΝΟΙΚΙΟ ΣΠΙΤΙΟΥ',
                'ΔΙΑΤΡΟΦΗ',
            ],
            'ΠΡΟΣΩΠΙΚΟ' => ['ΜΗΝΙΑΙΟΣ ΜΙΣΘΟΣ', 'ΗΜΕΡΟΜΙΣΘΙΟ', 'ΑΣΦΑΛΙΣΤΙΚΕΣ ΕΙΣΦΟΡΕΣ', 'ΜΕΤΑΚΙΝΗΣΗ'],
            'ΙΑΤΡΙΚΑ' => [
                'ΚΑΡΔΙΟΛΟΓΙΚΟΣ',
                'ΟΡΘΟΠΕΔΙΚΟΣ',
                'ΦΥΣΙΚΟΘΕΡΑΠΕΙΑ',
                'ΜΑΓΝΗΤΙΚΗ',
                'ΑΚΤΙΝΟΓΡΑΦΙΑ',
                'ΦΑΡΜΑΚΑ',
                'ΑΣΦΑΛΙΣΗ ΑΘΛΗΤΗ',
                'ΝΟΣΗΛΕΙΑ',
            ],
            'ΕΞΟΠΛΙΣΜΟΣ / ΥΛΙΚΑ' => [
                'ΣΤΟΛΕΣ',
                'ΜΠΑΛΕΣ',
                'ΠΑΠΟΥΤΣΙΑ',
                'ΙΜΑΤΙΣΜΟΣ',
                'ΑΝΑΛΩΣΙΜΑ',
                'ΙΑΤΡΙΚΟΣ ΕΞΟΠΛΙΣΜΟΣ',
                'ΤΕΧΝΟΛΟΓΙΚΟΣ ΕΞΟΠΛΙΣΜΟΣ',
                'ΑΛΛΟΣ ΕΞΟΠΛΙΣΜΟΣ',
            ],
            'ΜΕΤΑΚΙΝΗΣΕΙΣ' => ['ΛΕΩΦΟΡΕΙΟ', 'ΚΑΥΣΙΜΑ', 'ΔΙΟΔΙΑ', 'ΑΕΡΟΠΟΡΙΚΑ', 'ΔΙΑΜΟΝΗ ΕΚΤΟΣ ΑΓΩΝΑ'],
            'ΑΣΦΑΛΙΣΤΡΑ / ΤΕΛΗ ΕΓΓΡΑΦΩΝ' => [
                'ΑΣΦΑΛΙΣΤΡΟ ΟΜΑΔΑΣ',
                'ΠΑΡΑΣΤΗΜΑ ΕΝΩΣΗΣ',
                'ΚΑΡΤΑ ΥΓΕΙΑΣ',
                'ΤΕΛΟΣ ΕΓΓΡΑΦΗΣ',
            ],
            'ΔΙΟΙΚΗΤΙΚΑ' => ['ΛΟΓΙΣΤΗΣ', 'ΔΙΚΗΓΟΡΟΣ', 'ΓΡΑΦΙΚΗ ΥΛΗ', 'ΤΡΑΠΕΖΙΚΑ ΕΞΟΔΑ', 'ΛΟΙΠΑ ΔΙΟΙΚΗΤΙΚΑ'],
            'ΕΚΔΗΛΩΣΕΙΣ' => ['ΔΙΟΡΓΑΝΩΣΗ', 'ΦΑΓΗΤΟ / ΚΕΤΕΡΙΝΓΚ', 'ΗΧΟΣ / ΦΩΤΙΣΜΟΣ', 'ΔΙΑΚΟΣΜΗΣΗ'],
            'MARKETING' => [
                'ΔΙΑΦΗΜΙΣΗ ONLINE',
                'ΕΝΤΥΠΑ / ΦΥΛΛΑΔΙΑ',
                'SOCIAL MEDIA',
                'BANNER / ΠΙΝΑΚΙΔΕΣ',
                'ΠΡΟΩΘΗΤΙΚΑ ΕΙΔΗ',
                'ΒΙΝΤΕΟ',
                'ΦΩΤΟΓΡΑΦΙΕΣ',
                'ΑΛΛΟ MARKETING',
            ],
            'ΛΟΙΠΑ ΕΞΟΔΑ' => ['ΑΠΡΟΣΒΛΕΠΤΑ', 'ΕΠΙΣΤΡΟΦΗ ΧΡΗΜΑΤΩΝ', 'ΜΕΤΑΓΡΑΦΗ ΑΘΛΗΤΗ / ΡΙΑΣ', 'ΑΛΛΟ'],
        ];
    }

    /**
     * Overlay stored/patched category lists onto a base map.
     * Categories present in $stored replace the base list entirely (deletes stick).
     * Categories only in $base remain so new defaults still appear until customized.
     *
     * @param  array<string, list<string>>  $base
     * @param  array<string, mixed>  $stored
     * @return array<string, list<string>>
     */
    private function mergeDescriptionMaps(array $base, array $stored): array
    {
        $out = [];
        foreach ($base as $category => $values) {
            if (! is_string($category) || $category === '') {
                continue;
            }
            $out[$category] = $this->sanitizeStringList($values);
        }

        foreach ($stored as $category => $values) {
            if (! is_string($category) || $category === '' || ! is_array($values)) {
                continue;
            }
            $out[$category] = $this->sanitizeStringList($values);
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function sanitizeStringList(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $out = [];
        $seen = [];
        foreach ($values as $item) {
            if (! is_string($item)) {
                continue;
            }
            $value = trim($item);
            if ($value === '' || isset($seen[$value])) {
                continue;
            }
            $seen[$value] = true;
            $out[] = $value;
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    public function roleLabels(): array
    {
        return [
            'admin' => 'Διαχειριστής συλλόγου',
            'doctor' => 'Ιατρός',
            'secretariat' => 'Γραμματεία',
            'coach' => 'Προπονητής',
            'staff' => 'Προσωπικό',
            'athlete' => 'Αθλητής',
            'parent' => 'Γονέας',
        ];
    }
}
