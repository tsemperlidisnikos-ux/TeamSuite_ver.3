<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Club extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'id',
        'name',
        'slug',
        'license_package_id',
        'enabled_modules',
        'logo_path',
        'primary_color',
        'accent_color',
        'is_active',
        'usage_starts_on',
        'usage_ends_on',
    ];

    protected function casts(): array
    {
        return [
            'enabled_modules' => 'array',
            'is_active' => 'boolean',
            'usage_starts_on' => 'date',
            'usage_ends_on' => 'date',
        ];
    }

    public const USAGE_EXPIRY_WARNING_DAYS = 7;

    public const USAGE_READ_ONLY_DAYS = 7;

    public function usageDenialMessage(?CarbonInterface $on = null): ?string
    {
        $today = ($on ?? now())->toDateString();

        if ($this->usage_starts_on && $today < $this->usage_starts_on->toDateString()) {
            return 'Η χρήση της εφαρμογής για αυτόν τον σύλλογο ξεκινά στις '.$this->usage_starts_on->format('d/m/Y').'.';
        }

        if ($this->usageReadOnlyEndsOn() && $today > $this->usageReadOnlyEndsOn()) {
            return 'Η χρήση της εφαρμογής για αυτόν τον σύλλογο έληξε στις '.$this->usage_ends_on->format('d/m/Y').'.';
        }

        return null;
    }

    public function isUsageReadOnly(?CarbonInterface $on = null): bool
    {
        if (! $this->usage_ends_on || $this->usageDenialMessage($on) !== null) {
            return false;
        }

        $today = ($on ?? now())->toDateString();

        return $today > $this->usage_ends_on->toDateString();
    }

    public function usageAllowsWrites(?CarbonInterface $on = null): bool
    {
        return $this->usageDenialMessage($on) === null && ! $this->isUsageReadOnly($on);
    }

    public function usageReadOnlyEndsOn(): ?string
    {
        return $this->usage_ends_on
            ? $this->usage_ends_on->copy()->addDays(self::USAGE_READ_ONLY_DAYS)->toDateString()
            : null;
    }

    public function usageReadOnlyMessage(?CarbonInterface $on = null): ?string
    {
        if (! $this->isUsageReadOnly($on) || ! $this->usage_ends_on) {
            return null;
        }

        $until = $this->usage_ends_on->copy()->addDays(self::USAGE_READ_ONLY_DAYS)->format('d/m/Y');

        return 'Η χρήση της εφαρμογής για αυτόν τον σύλλογο έληξε στις '.$this->usage_ends_on->format('d/m/Y').'. Έως '.$until.' επιτρέπεται μόνο ανάγνωση, χωρίς καταχωρήσεις και εκτυπώσεις.';
    }

    /**
     * @return array{ends_on: string, read_only_until: string, message: string}|null
     */
    public function usageReadOnlyNotice(?CarbonInterface $on = null): ?array
    {
        $message = $this->usageReadOnlyMessage($on);
        if ($message === null || ! $this->usage_ends_on) {
            return null;
        }

        return [
            'ends_on' => $this->usage_ends_on->toDateString(),
            'read_only_until' => $this->usageReadOnlyEndsOn(),
            'message' => $message,
        ];
    }

    public function usageDaysRemaining(?CarbonInterface $on = null): ?int
    {
        if (! $this->usage_ends_on) {
            return null;
        }

        $today = ($on ?? now())->copy()->startOfDay();
        $endsOn = $this->usage_ends_on->copy()->startOfDay();

        return (int) $today->diffInDays($endsOn, false);
    }

    /**
     * @return array{days_remaining: int, ends_on: string, message: string}|null
     */
    public function usageExpiryWarning(?CarbonInterface $on = null): ?array
    {
        if ($this->usageDenialMessage($on) !== null) {
            return null;
        }

        $daysRemaining = $this->usageDaysRemaining($on);
        if ($daysRemaining === null || $daysRemaining < 0 || $daysRemaining > self::USAGE_EXPIRY_WARNING_DAYS) {
            return null;
        }

        $endsOn = $this->usage_ends_on->format('d/m/Y');
        $message = match (true) {
            $daysRemaining === 0 => 'Η χρήση της εφαρμογής για αυτόν τον σύλλογο λήγει σήμερα, '.$endsOn.'.',
            $daysRemaining === 1 => 'Η χρήση της εφαρμογής για αυτόν τον σύλλογο λήγει αύριο, '.$endsOn.'.',
            default => 'Η χρήση της εφαρμογής για αυτόν τον σύλλογο λήγει σε '.$daysRemaining.' ημέρες, στις '.$endsOn.'.',
        };

        return [
            'days_remaining' => $daysRemaining,
            'ends_on' => $this->usage_ends_on->toDateString(),
            'message' => $message,
        ];
    }

    public function licensePackage(): BelongsTo
    {
        return $this->belongsTo(LicensePackage::class);
    }

    public function settings(): HasOne
    {
        return $this->hasOne(ClubSetting::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot(['role', 'permissions', 'finance_own_entries_only', 'is_active'])
            ->withTimestamps();
    }

    public function backups(): HasMany
    {
        return $this->hasMany(ClubBackup::class);
    }

    public function athletes(): HasMany
    {
        return $this->hasMany(Athlete::class);
    }
}
