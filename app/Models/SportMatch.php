<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClub;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SportMatch extends Model
{
    use BelongsToClub, HasUuids, SoftDeletes;

    protected $table = 'matches';

    protected $fillable = [
        'club_id',
        'academy_class_id',
        'starts_at',
        'opponent',
        'venue',
        'home_away',
        'score_for',
        'score_against',
        'status',
        'legacy_id',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    /**
     * Repair fields corrupted by legacy Vercel import shape:
     * venue held home/away, location/date/time lived in meta.
     */
    public function normalizeLegacyImport(): bool
    {
        $meta = is_array($this->meta) ? $this->meta : [];
        $dirty = false;

        $venue = trim((string) ($this->venue ?? ''));
        $homeAway = trim((string) ($this->home_away ?? ''));
        $location = trim((string) ($meta['location'] ?? ''));

        if ($homeAway === '' && in_array($venue, ['home', 'away', 'neutral'], true)) {
            $this->home_away = $venue;
            $venue = '';
            $dirty = true;
        }

        if ($venue === '' && $location !== '') {
            $this->venue = $location;
            $dirty = true;
        } elseif ($venue !== '' && in_array($venue, ['home', 'away', 'neutral'], true) && $location !== '') {
            $this->venue = $location;
            $dirty = true;
        } elseif ($venue === '' && $location === '') {
            $this->venue = null;
        } elseif ($dirty && $venue === '') {
            $this->venue = null;
        }

        $metaDate = trim((string) ($meta['date'] ?? ''));
        if ($metaDate !== '') {
            $metaTime = trim((string) ($meta['time'] ?? $meta['startTime'] ?? '00:00'));
            if (preg_match('/^\d{1,2}:\d{2}$/', $metaTime) === 1) {
                $metaTime .= ':00';
            }
            try {
                $parsed = Carbon::parse($metaDate.' '.$metaTime);
                if ($this->starts_at === null || ! $this->starts_at->equalTo($parsed)) {
                    $this->starts_at = $parsed;
                    $dirty = true;
                }
            } catch (\Throwable) {
                // keep existing starts_at
            }
        }

        if ($this->score_for === null && array_key_exists('ourScore', $meta) && $meta['ourScore'] !== null && $meta['ourScore'] !== '') {
            $this->score_for = (int) $meta['ourScore'];
            $dirty = true;
        }
        if ($this->score_against === null && array_key_exists('opponentScore', $meta) && $meta['opponentScore'] !== null && $meta['opponentScore'] !== '') {
            $this->score_against = (int) $meta['opponentScore'];
            $dirty = true;
        }

        if ($dirty) {
            $this->save();
        }

        return $dirty;
    }
}
