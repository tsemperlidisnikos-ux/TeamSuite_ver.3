<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformWaitlist extends Model
{
    use HasUuids;

    protected $table = 'platform_waitlist';

    protected $fillable = [
        'club_name',
        'contact_name',
        'email',
        'phone',
        'status',
        'notes',
        'club_id',
        'user_id',
    ];

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function accountReady(): bool
    {
        return $this->status === 'approved'
            && filled($this->club_id)
            && filled($this->user_id);
    }
}
