<?php

namespace App\Services\Backup;

use App\Services\Platform\PlatformConfigService;
use Carbon\CarbonImmutable;

class PlatformBackupScheduleService
{
    public function __construct(
        private readonly PlatformConfigService $config,
    ) {}

    /**
     * @return list<'fullApp'|'perClub'>
     */
    public function dueScheduleKeys(?CarbonImmutable $at = null): array
    {
        $at ??= CarbonImmutable::now((string) config('app.timezone'));
        $schedules = $this->config->get()['backupSchedules'] ?? $this->config->defaultBackupSchedules();
        $due = [];

        foreach (['fullApp', 'perClub'] as $key) {
            $rule = is_array($schedules[$key] ?? null) ? $schedules[$key] : [];
            if ($this->isDue($rule, $at)) {
                $due[] = $key;
            }
        }

        return $due;
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    public function isDue(array $rule, CarbonImmutable $at): bool
    {
        if (! ($rule['enabled'] ?? false)) {
            return false;
        }

        $occurrence = $this->latestOccurrence($rule, $at);
        if ($occurrence === null) {
            return false;
        }

        $lastRunAt = $rule['lastRunAt'] ?? null;
        if (! is_string($lastRunAt) || $lastRunAt === '') {
            return true;
        }

        return CarbonImmutable::parse($lastRunAt)
            ->timezone((string) config('app.timezone'))
            ->lt($occurrence);
    }

    public function markRan(string $key, ?CarbonImmutable $at = null): void
    {
        if (! in_array($key, ['fullApp', 'perClub'], true)) {
            return;
        }

        $schedules = $this->config->get()['backupSchedules'] ?? $this->config->defaultBackupSchedules();
        if (! isset($schedules[$key]) || ! is_array($schedules[$key])) {
            return;
        }

        $schedules[$key]['lastRunAt'] = ($at ?? CarbonImmutable::now((string) config('app.timezone')))->toIso8601String();
        $this->config->update(['backupSchedules' => $schedules]);
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function latestOccurrence(array $rule, CarbonImmutable $at): ?CarbonImmutable
    {
        $time = is_string($rule['timeLocal'] ?? null) ? $rule['timeLocal'] : '02:00';
        if (! preg_match('/^(\d{2}):(\d{2})$/', $time, $parts)) {
            return null;
        }

        $hour = (int) $parts[1];
        $minute = (int) $parts[2];
        $frequency = is_string($rule['frequency'] ?? null) ? $rule['frequency'] : 'daily';

        if ($frequency === 'weekly') {
            $weekday = max(0, min(6, (int) ($rule['dayOfWeek'] ?? 1)));
            $candidate = $at->setTime($hour, $minute, 0);
            for ($daysBack = 0; $daysBack < 7; $daysBack++) {
                $occurrence = $candidate->subDays($daysBack);
                if ((int) $occurrence->dayOfWeek === $weekday && $occurrence->lte($at)) {
                    return $occurrence;
                }
            }

            return null;
        }

        if ($frequency === 'monthly') {
            $day = max(1, min(28, (int) ($rule['dayOfMonth'] ?? 1)));
            $thisMonth = $at->startOfMonth()->setTime($hour, $minute, 0)->day($day);
            if ($thisMonth->lte($at)) {
                return $thisMonth;
            }

            return $at->subMonthNoOverflow()->startOfMonth()->setTime($hour, $minute, 0)->day($day);
        }

        $today = $at->setTime($hour, $minute, 0);
        if ($today->lte($at)) {
            return $today;
        }

        return $today->subDay();
    }
}
