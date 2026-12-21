<?php

namespace App\Http\Controllers\Admin;

use App\Models\Athlete;
use App\Models\GalleryPhoto;
use App\Support\FamilyRoleAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Response;

class PhotoController extends ClubResourceController
{
    protected function resourceKey(): string
    {
        return 'photos';
    }

    public function index(Request $request): Response
    {
        $response = parent::index($request);
        $isFamily = FamilyRoleAccess::isFamily($request);
        $athletes = $isFamily
            ? collect()
            : $this->clubQuery(Athlete::class, $request)
                ->where('status', 'active')
                ->orderBy('last_name')
                ->get(['id', 'first_name', 'last_name', 'meta']);

        $consent = $athletes->filter(function (Athlete $athlete) {
            $meta = is_array($athlete->meta) ? $athlete->meta : [];
            $items = is_array($meta['gdpr_items'] ?? null) ? $meta['gdpr_items'] : [];
            $photoUse = ($items['photoUse'] ?? $items['photo_use'] ?? false) === true
                || ($items['photoUse'] ?? '') === '1'
                || ($items['photo_use'] ?? '') === '1';
            $gallery = ($items['gallery'] ?? false) === true || ($items['gallery'] ?? '') === '1';

            return $photoUse && $gallery;
        })->map(fn (Athlete $a) => [
            'id' => $a->id,
            'name' => trim($a->last_name.' '.$a->first_name),
        ])->values();

        $photos = GalleryPhoto::query()->withoutGlobalScopes()
            ->where('club_id', $this->clubId($request))
            ->latest()
            ->get()
            ->map(function (GalleryPhoto $photo) {
                $meta = is_array($photo->meta) ? $photo->meta : [];
                $path = (string) $photo->path;
                $url = $path;
                if ($path !== '' && ! str_starts_with($path, 'http') && ! str_starts_with($path, '/')) {
                    $url = Storage::disk('public')->url($path);
                }

                return [
                    'id' => $photo->id,
                    'title' => $photo->title,
                    'path' => $path,
                    'url' => $url,
                    'album' => $meta['album'] ?? '',
                    'athlete_ids' => $meta['athlete_ids'] ?? [],
                    'gdpr_cleared' => (bool) $photo->gdpr_cleared,
                    'created_at' => optional($photo->created_at)->toIso8601String(),
                ];
            })
            ->values();

        return $response->with([
            'photos' => $photos,
            'consentAthletes' => $consent,
            'canManage' => ! $isFamily,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validatedPhoto($request, true);
        $this->clubResourceStore($request, GalleryPhoto::class, $payload);

        return $this->redirectToIndex('admin.photos', 'Η φωτογραφία ανέβηκε.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $payload = $this->validatedPhoto($request, false);
        $this->clubResourceUpdate($request, GalleryPhoto::class, $id, $payload);

        return $this->redirectToIndex('admin.photos', 'Η φωτογραφία ενημερώθηκε.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedPhoto(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'title' => [$creating ? 'nullable' : 'nullable', 'string', 'max:200'],
            'path' => ['nullable', 'string', 'max:500'],
            'album' => ['nullable', 'string', 'max:120'],
            'gdpr_cleared' => ['nullable', 'boolean'],
            'athlete_ids' => ['nullable', 'array'],
            'athlete_ids.*' => ['uuid'],
            'file' => [$creating ? 'required_without:path' : 'nullable', 'file', 'image', 'max:4096'],
        ]);

        $path = $data['path'] ?? null;
        if ($request->hasFile('file')) {
            $path = $request->file('file')->store('gallery', 'public');
        }

        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            $title = $request->file('file')?->getClientOriginalName() ?: 'Φωτογραφία';
        }

        return [
            'title' => $title,
            'path' => $path ?: 'pending',
            'gdpr_cleared' => filter_var($data['gdpr_cleared'] ?? false, FILTER_VALIDATE_BOOLEAN)
                || ! empty($data['athlete_ids']),
            'meta' => [
                'album' => $data['album'] ?? '',
                'athlete_ids' => $data['athlete_ids'] ?? [],
            ],
        ];
    }
}
