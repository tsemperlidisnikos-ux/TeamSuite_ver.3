<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClub;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AthleteDocument extends Model
{
    use BelongsToClub, HasUuids;

    public const KIND_HEALTH_CARD = 'health_card';

    public const KIND_PHOTO = 'photo';

    public const KIND_CONSENT = 'consent';

    public const KIND_OTHER = 'other';

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'club_id',
        'athlete_id',
        'uploaded_by',
        'kind',
        'disk',
        'path',
        'original_name',
        'mime',
        'size_bytes',
        'status',
        'expires_on',
        'reviewed_by',
        'reviewed_at',
        'review_note',
        'legacy_id',
    ];

    protected function casts(): array
    {
        return [
            'expires_on' => 'date',
            'reviewed_at' => 'datetime',
            'size_bytes' => 'integer',
        ];
    }

    /** @return list<string> */
    public static function kinds(): array
    {
        return [
            self::KIND_HEALTH_CARD,
            self::KIND_PHOTO,
            self::KIND_CONSENT,
            self::KIND_OTHER,
        ];
    }

    public static function kindLabel(string $kind): string
    {
        return match ($kind) {
            self::KIND_HEALTH_CARD => 'Κάρτα υγείας',
            self::KIND_PHOTO => 'Φωτογραφία',
            self::KIND_CONSENT => 'Συναίνεση',
            default => 'Άλλο έγγραφο',
        };
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::STATUS_APPROVED => 'Εγκρίθηκε',
            self::STATUS_REJECTED => 'Απορρίφθηκε',
            default => 'Σε έλεγχο',
        };
    }

    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return array<string, mixed>
     */
    public function toPortalArray(): array
    {
        return [
            'id' => $this->id,
            'athlete_id' => $this->athlete_id,
            'kind' => $this->kind,
            'kind_label' => self::kindLabel($this->kind),
            'original_name' => $this->original_name,
            'status' => $this->status,
            'status_label' => self::statusLabel($this->status),
            'expires_on' => optional($this->expires_on)->format('Y-m-d'),
            'review_note' => $this->review_note,
            'created_at' => optional($this->created_at)?->toIso8601String(),
            'file_url' => route('athlete-documents.file', $this->id),
        ];
    }
}
