<?php

namespace App\Models;

use App\Services\Audit\ClubActivityNarrator;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClubActivityLog extends Model
{
    use HasUuids;

    protected $fillable = [
        'club_id',
        'user_id',
        'action',
        'summary',
        'description',
        'subject_type',
        'subject_id',
        'ip_address',
        'meta',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    #[Scope]
    protected function ofKind(Builder $query, string $kind): void
    {
        $query->where(function (Builder $inner) use ($kind) {
            $inner->where('meta->kind', $kind);

            if ($kind === 'read') {
                $inner->orWhere('action', 'like', '%.view');
            } elseif ($kind === 'export') {
                $inner->orWhere('action', 'like', '%.export')
                    ->orWhere('action', 'like', '%.download');
            } elseif ($kind === 'failed') {
                $inner->orWhere('action', 'like', '%.failed');
            } elseif ($kind === 'auth') {
                $inner->orWhere('action', 'like', 'auth.%');
            } else {
                $inner->orWhere(function (Builder $legacy) {
                    $legacy->whereNull('meta->kind')
                        ->where('action', 'not like', '%.view')
                        ->where('action', 'not like', '%.export')
                        ->where('action', 'not like', '%.download')
                        ->where('action', 'not like', '%.failed')
                        ->where('action', 'not like', 'auth.%');
                });
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function toFeedArray(): array
    {
        $meta = is_array($this->meta) ? $this->meta : [];
        $kind = is_string($meta['kind'] ?? null) && $meta['kind'] !== ''
            ? $meta['kind']
            : app(ClubActivityNarrator::class)->kindForAction((string) $this->action);

        $summary = (string) $this->summary;
        $description = trim((string) $this->description);
        if (
            $description !== ''
            && (
                in_array($summary, ['Άνοιξε σελίδα', 'Έκανε εξαγωγή', 'Άνοιξε ενότητα οθόνης'], true)
                || str_starts_with($summary, 'Εκτέλεσε ενέργεια')
            )
        ) {
            $summary = rtrim($description, '.');
        }

        return [
            'id' => $this->id,
            'occurred_at' => optional($this->occurred_at)->toIso8601String(),
            'date' => optional($this->occurred_at)?->timezone(config('app.timezone'))->format('Y-m-d'),
            'time' => optional($this->occurred_at)?->timezone(config('app.timezone'))->format('H:i:s'),
            'user_name' => $this->user?->name ?? 'Σύστημα',
            'user_email' => $this->user?->email,
            'action' => $this->action,
            'summary' => $summary,
            'description' => $this->description,
            'ip_address' => $this->ip_address,
            'impersonator_name' => $meta['impersonator_name'] ?? null,
            'actor_role' => $meta['actor_role'] ?? null,
            'kind' => $kind,
            'kind_label' => app(ClubActivityNarrator::class)->kindLabel($kind),
            'path' => $meta['path'] ?? null,
            'user_agent' => $meta['user_agent'] ?? null,
            'result' => $meta['result'] ?? null,
            'changes' => is_array($meta['changes'] ?? null) ? $meta['changes'] : [],
        ];
    }
}
