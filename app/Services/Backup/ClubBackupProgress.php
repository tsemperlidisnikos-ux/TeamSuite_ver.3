<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\Cache;

class ClubBackupProgress
{
    public const MESSAGE = 'Γίνεται backup. Μην κάνετε καμία καταχώρηση ή κίνηση μέχρι να ολοκληρωθεί.';

    private const ALL_KEY = 'teamsuite.club-backup.all';

    private const CLUB_KEY_PREFIX = 'teamsuite.club-backup.club.';

    private const TTL_SECONDS = 1800;

    public function startAll(): void
    {
        Cache::put(self::ALL_KEY, true, now()->addSeconds(self::TTL_SECONDS));
    }

    public function finishAll(): void
    {
        Cache::forget(self::ALL_KEY);
    }

    public function startClub(string $clubId): void
    {
        if ($clubId === '') {
            return;
        }

        $this->increment($this->clubKey($clubId));
    }

    public function finishClub(string $clubId): void
    {
        if ($clubId === '') {
            return;
        }

        $this->decrement($this->clubKey($clubId));
    }

    public function isActiveFor(?string $clubId): bool
    {
        if (! filled($clubId)) {
            return false;
        }

        if (Cache::get(self::ALL_KEY) === true) {
            return true;
        }

        return $this->count($this->clubKey($clubId)) > 0;
    }

    /**
     * @return array{active: bool, message: string}
     */
    public function noticeFor(?string $clubId): array
    {
        return [
            'active' => $this->isActiveFor($clubId),
            'message' => self::MESSAGE,
        ];
    }

    private function increment(string $key): void
    {
        Cache::put($key, $this->count($key) + 1, now()->addSeconds(self::TTL_SECONDS));
    }

    private function decrement(string $key): void
    {
        $next = $this->count($key) - 1;
        if ($next <= 0) {
            Cache::forget($key);

            return;
        }

        Cache::put($key, $next, now()->addSeconds(self::TTL_SECONDS));
    }

    private function count(string $key): int
    {
        return max(0, (int) Cache::get($key, 0));
    }

    private function clubKey(string $clubId): string
    {
        return self::CLUB_KEY_PREFIX.$clubId;
    }
}
