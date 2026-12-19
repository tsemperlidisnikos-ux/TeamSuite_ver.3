<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClub;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Training extends Model
{
    use BelongsToClub, HasUuids, SoftDeletes;

    protected $fillable = [
        'club_id',
        'academy_class_id',
        'coach_id',
        'facility_id',
        'starts_at',
        'ends_at',
        'title',
        'status',
        'notes',
        'legacy_id',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public static function isLegacyPlaceholder(?string $value): bool
    {
        $value = trim((string) $value);

        return $value !== '' && preg_match('/^Legacy(?:\s+trn_[A-Za-z0-9]+)?$/', $value) === 1;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function locationLabel(?string $title, array $meta, ?string $facilityName = null): string
    {
        foreach ([$facilityName, $meta['location'] ?? null, $title] as $candidate) {
            $value = trim((string) $candidate);
            if ($value !== '' && ! self::isLegacyPlaceholder($value)) {
                return $value;
            }
        }

        return '—';
    }

    /**
     * Legacy imports stored an empty court as "Legacy trn_…".
     */
    public function normalizeLegacyImport(): bool
    {
        if (! self::isLegacyPlaceholder($this->title)) {
            return false;
        }

        $meta = is_array($this->meta) ? $this->meta : [];
        $location = trim((string) ($meta['location'] ?? ''));
        $this->title = ($location !== '' && ! self::isLegacyPlaceholder($location)) ? $location : null;
        $this->save();

        return true;
    }
}
