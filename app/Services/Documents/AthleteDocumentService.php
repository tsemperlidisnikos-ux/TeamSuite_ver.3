<?php

namespace App\Services\Documents;

use App\Models\Athlete;
use App\Models\AthleteDocument;
use App\Models\ParentAthleteLink;
use App\Models\User;
use App\Services\Audit\ClubActivityLogger;
use App\Support\Roles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AthleteDocumentService
{
    public function __construct(
        private readonly ClubActivityLogger $activity,
    ) {}

    public function storeFromParent(
        User $parent,
        string $clubId,
        string $athleteId,
        string $kind,
        UploadedFile $file,
        ?string $expiresOn,
    ): AthleteDocument {
        $this->assertParentLinked($parent, $clubId, $athleteId);

        $athlete = Athlete::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->whereKey($athleteId)
            ->firstOrFail();

        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $path = $file->storeAs(
            'club-documents/'.$clubId,
            (string) Str::uuid().'.'.$extension,
            'public',
        );

        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages([
                'file' => 'Το αρχείο δεν αποθηκεύτηκε. Δοκιμάστε ξανά.',
            ]);
        }

        return DB::transaction(function () use ($parent, $clubId, $athlete, $kind, $file, $expiresOn, $path) {
            $previous = AthleteDocument::query()->withoutGlobalScopes()
                ->where('club_id', $clubId)
                ->where('athlete_id', $athlete->id)
                ->where('kind', $kind)
                ->where('status', AthleteDocument::STATUS_PENDING)
                ->get();

            foreach ($previous as $old) {
                $this->deleteStoredFile($old);
                $old->delete();
            }

            $document = AthleteDocument::query()->withoutGlobalScopes()->create([
                'id' => (string) Str::uuid(),
                'club_id' => $clubId,
                'athlete_id' => $athlete->id,
                'uploaded_by' => $parent->id,
                'kind' => $kind,
                'disk' => 'public',
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 180),
                'mime' => $file->getMimeType(),
                'size_bytes' => (int) $file->getSize(),
                'status' => AthleteDocument::STATUS_PENDING,
                'expires_on' => $kind === AthleteDocument::KIND_HEALTH_CARD ? $expiresOn : null,
            ]);

            $this->activity->record(
                $clubId,
                'athlete_document.uploaded',
                'Ανέβηκε έγγραφο αθλητή',
                AthleteDocument::kindLabel($kind).' για '.$athlete->last_name.' '.$athlete->first_name,
                AthleteDocument::class,
                $document->id,
                ['athlete_id' => $athlete->id, 'kind' => $kind],
                $parent,
            );

            return $document;
        });
    }

    public function review(
        User $reviewer,
        AthleteDocument $document,
        string $status,
        ?string $note,
        ?string $expiresOn,
    ): AthleteDocument {
        if (! in_array($status, [AthleteDocument::STATUS_APPROVED, AthleteDocument::STATUS_REJECTED], true)) {
            throw ValidationException::withMessages([
                'status' => 'Μη έγκυρη απόφαση ελέγχου.',
            ]);
        }

        return DB::transaction(function () use ($reviewer, $document, $status, $note, $expiresOn) {
            $document->fill([
                'status' => $status,
                'review_note' => $note,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'expires_on' => $document->kind === AthleteDocument::KIND_HEALTH_CARD
                    ? ($expiresOn ?: optional($document->expires_on)?->format('Y-m-d'))
                    : $document->expires_on,
            ])->save();

            if ($status === AthleteDocument::STATUS_APPROVED) {
                $this->applyApproval($document);
            }

            $athlete = Athlete::query()->withoutGlobalScopes()->whereKey($document->athlete_id)->first();
            $athleteName = $athlete
                ? trim($athlete->last_name.' '.$athlete->first_name)
                : 'αθλητή';

            $this->activity->record(
                $document->club_id,
                'athlete_document.'.$status,
                $status === AthleteDocument::STATUS_APPROVED ? 'Εγκρίθηκε έγγραφο αθλητή' : 'Απορρίφθηκε έγγραφο αθλητή',
                AthleteDocument::kindLabel($document->kind).' για '.$athleteName,
                AthleteDocument::class,
                $document->id,
                ['athlete_id' => $document->athlete_id, 'kind' => $document->kind],
                $reviewer,
            );

            return $document->fresh();
        });
    }

    public function userCanAccess(User $user, AthleteDocument $document): bool
    {
        if ($user->is_platform_admin) {
            return true;
        }

        $club = $user->activeClub;
        if (! $club || (string) $club->id !== (string) $document->club_id) {
            return false;
        }

        $role = $user->roleInClub($club);
        if (Roles::canReviewAthleteDocuments(false, $role)) {
            return true;
        }

        if ($role !== Roles::PARENT) {
            return false;
        }

        return ParentAthleteLink::query()->withoutGlobalScopes()
            ->where('club_id', $document->club_id)
            ->where('parent_user_id', $user->id)
            ->where('athlete_id', $document->athlete_id)
            ->exists();
    }

    private function applyApproval(AthleteDocument $document): void
    {
        $athlete = Athlete::query()->withoutGlobalScopes()
            ->whereKey($document->athlete_id)
            ->first();

        if (! $athlete) {
            return;
        }

        if ($document->kind === AthleteDocument::KIND_HEALTH_CARD) {
            $athlete->health_card = true;
            if ($document->expires_on) {
                $athlete->health_card_expires = $document->expires_on;
            }
            $athlete->save();

            return;
        }

        if ($document->kind === AthleteDocument::KIND_CONSENT) {
            $athlete->gdpr_consent = 'full';
            $athlete->save();

            return;
        }

        if ($document->kind === AthleteDocument::KIND_PHOTO) {
            $athlete->mergeMeta([
                'photo_url' => route('athlete-documents.file', $document->id),
            ]);
            $athlete->save();
        }
    }

    private function assertParentLinked(User $parent, string $clubId, string $athleteId): void
    {
        $linked = ParentAthleteLink::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->where('parent_user_id', $parent->id)
            ->where('athlete_id', $athleteId)
            ->exists();

        if (! $linked) {
            throw ValidationException::withMessages([
                'athlete_id' => 'Ο αθλητής δεν είναι συνδεδεμένος με τον λογαριασμό σας.',
            ]);
        }
    }

    private function deleteStoredFile(AthleteDocument $document): void
    {
        if ($document->path !== '' && Storage::disk($document->disk)->exists($document->path)) {
            Storage::disk($document->disk)->delete($document->path);
        }
    }
}
