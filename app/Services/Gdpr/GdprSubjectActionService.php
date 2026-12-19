<?php

namespace App\Services\Gdpr;

use App\Models\AmkaAccessLog;
use App\Models\Athlete;
use App\Models\ClubSetting;
use App\Models\GalleryPhoto;
use App\Models\GdprAuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class GdprSubjectActionService
{
    /**
     * @return list<string>
     */
    public function sensitiveMetaKeys(): array
    {
        return [
            'blood_type',
            'allergies',
            'chronic_conditions',
            'medication',
            'doctor_name',
            'doctor_phone',
        ];
    }

    public function revokeConsent(Athlete $athlete, ?User $actor): void
    {
        $meta = is_array($athlete->meta) ? $athlete->meta : [];
        $meta['gdpr_items'] = [
            'personalData' => false,
            'photoUse' => false,
            'gallery' => false,
            'communication' => false,
            'medical' => false,
            'amkaHealthCard' => false,
        ];
        $athlete->forceFill([
            'gdpr_consent' => 'locked',
            'meta' => $meta,
        ])->save();

        $this->audit($athlete, $actor, 'revoke_consent', 'Consent revoked');
    }

    public function erase(Athlete $athlete, ?User $actor): void
    {
        $meta = is_array($athlete->meta) ? $athlete->meta : [];
        foreach ([
            'father_email',
            'mother_email',
            'preferred_parent_email',
            'mother_phone',
            'address',
            'postal_code',
            'city',
            'county',
            'comments',
            'emergency_name',
            'emergency_phone',
            'emergency_relation',
            'photo_url',
            'amka_consent_at',
            ...$this->sensitiveMetaKeys(),
        ] as $key) {
            $meta[$key] = '';
        }
        $meta['gdpr_items'] = [
            'personalData' => false,
            'photoUse' => false,
            'gallery' => false,
            'communication' => false,
            'medical' => false,
            'amkaHealthCard' => false,
        ];

        $athlete->forceFill([
            'first_name' => 'Διαγραμμένο',
            'last_name' => 'Υποκείμενο',
            'email' => null,
            'phone' => null,
            'guardian_name' => null,
            'guardian_phone' => null,
            'amka_encrypted' => null,
            'amka_fingerprint' => null,
            'health_card' => false,
            'health_card_expires' => null,
            'status' => 'inactive',
            'gdpr_consent' => 'locked',
            'meta' => $meta,
        ])->save();

        $this->deleteAthletePhotos($athlete);
        $this->audit($athlete, $actor, 'erase', 'Subject anonymized');
    }

    /**
     * @return array{cleaned: int, months: int, cutoff: string}
     */
    public function applySensitiveRetention(ClubSetting $settings, string $clubId, ?User $actor): array
    {
        $months = max(1, (int) ($settings->data_retention_months ?? 24));
        $cutoff = now()->subMonths($months)->toDateString();
        $cleaned = 0;

        Athlete::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->where('status', 'inactive')
            ->whereDate('enrolled_at', '<=', $cutoff)
            ->each(function (Athlete $athlete) use (&$cleaned) {
                if ($this->clearSensitiveFields($athlete)) {
                    $cleaned++;
                }
            });

        $this->auditClub($clubId, $actor, 'retention', "cleaned={$cleaned}, cutoff={$cutoff}");

        return [
            'cleaned' => $cleaned,
            'months' => $months,
            'cutoff' => $cutoff,
        ];
    }

    /**
     * @return array{cleanedAthletes: int, removedPhotos: int, prunedLogs: int}
     */
    public function applyFullRetention(ClubSetting $settings, string $clubId, ?User $actor): array
    {
        $sensitive = $this->applySensitiveRetention($settings, $clubId, $actor);
        $photoCutoff = now()->subMonths(24);
        $removedPhotos = 0;

        GalleryPhoto::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->where('created_at', '<', $photoCutoff)
            ->each(function (GalleryPhoto $photo) use (&$removedPhotos) {
                $this->deletePhotoFile($photo);
                $photo->delete();
                $removedPhotos++;
            });

        $logCutoff = now()->subMonths(12);
        $prunedLogs = AmkaAccessLog::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->where('created_at', '<', $logCutoff)
            ->delete();
        $prunedLogs += GdprAuditLog::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->where('created_at', '<', $logCutoff)
            ->delete();

        $this->auditClub(
            $clubId,
            $actor,
            'retention',
            "athletes={$sensitive['cleaned']}, photos={$removedPhotos}, logs={$prunedLogs}",
        );

        return [
            'cleanedAthletes' => $sensitive['cleaned'],
            'removedPhotos' => $removedPhotos,
            'prunedLogs' => $prunedLogs,
        ];
    }

    public function clearAmkaLogs(string $clubId, ?User $actor): int
    {
        $deleted = AmkaAccessLog::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->delete();

        $this->auditClub($clubId, $actor, 'clear_amka_logs', "deleted={$deleted}");

        return $deleted;
    }

    private function clearSensitiveFields(Athlete $athlete): bool
    {
        $meta = is_array($athlete->meta) ? $athlete->meta : [];
        $changed = filled($athlete->amka_encrypted)
            || (bool) $athlete->health_card
            || filled($athlete->health_card_expires);

        foreach ($this->sensitiveMetaKeys() as $key) {
            if (filled($meta[$key] ?? null)) {
                $changed = true;
            }
            $meta[$key] = '';
        }

        if (! $changed) {
            return false;
        }

        $athlete->forceFill([
            'amka_encrypted' => null,
            'amka_fingerprint' => null,
            'health_card' => false,
            'health_card_expires' => null,
            'meta' => $meta,
        ])->save();

        return true;
    }

    private function deleteAthletePhotos(Athlete $athlete): void
    {
        GalleryPhoto::query()->withoutGlobalScopes()
            ->where('club_id', $athlete->club_id)
            ->get()
            ->each(function (GalleryPhoto $photo) use ($athlete) {
                $ids = $photo->meta['athlete_ids'] ?? [];
                if (! is_array($ids) || ! in_array($athlete->id, $ids, true)) {
                    return;
                }
                $this->deletePhotoFile($photo);
                $photo->delete();
            });
    }

    private function deletePhotoFile(GalleryPhoto $photo): void
    {
        if (filled($photo->path)) {
            Storage::disk('public')->delete($photo->path);
        }
    }

    private function audit(Athlete $athlete, ?User $actor, string $action, string $detail): void
    {
        $this->auditClub($athlete->club_id, $actor, $action, $detail, $athlete->id);
    }

    private function auditClub(string $clubId, ?User $actor, string $action, string $detail, ?string $athleteId = null): void
    {
        GdprAuditLog::query()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $clubId,
            'user_id' => $actor?->id,
            'action' => $action,
            'meta' => [
                'detail' => $detail,
                'athlete_id' => $athleteId,
            ],
        ]);
    }
}
