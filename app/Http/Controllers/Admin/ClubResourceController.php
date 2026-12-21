<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesClubResources;
use App\Http\Controllers\Controller;
use App\Models\AcademyClass;
use App\Models\Sport;
use App\Models\Training;
use App\Support\AdminClubResources;
use App\Support\FamilyRoleAccess;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

abstract class ClubResourceController extends Controller
{
    use HandlesClubResources;

    abstract protected function resourceKey(): string;

    protected function config(): array
    {
        return AdminClubResources::get($this->resourceKey());
    }

    public function index(Request $request): Response
    {
        $config = $this->config();
        $columnKeys = array_column($config['columns'], 'key');
        $fieldKeys = array_values(array_unique(array_merge(
            array_column($config['fields'], 'name'),
            ['meta', 'starts_at', 'ends_at', 'academy_class_id', 'score_for', 'score_against', 'home_away', 'status', 'title', 'notes', 'stock_qty', 'sku', 'direction'],
            $this->resourceKey() === 'trainings' ? ['facility_id'] : [],
        )));
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $role = trim((string) $request->query('role', ''));

        $paginator = $this->clubResourceIndex(
            $request,
            $config['model'],
            $columnKeys,
            (int) ($config['per_page'] ?? 10_000),
            $fieldKeys,
            $q,
            $status,
            $config['search'] ?? [],
            $config['status_field'] ?? null,
            $config['order_by'] ?? null,
            $this->resourceKey() === 'staff' ? $role : '',
            $this->resourceKey() === 'staff' ? 'role_title' : null,
            $config['order_nearest'] ?? null,
        );

        $paginator->setCollection(
            $paginator->getCollection()->map(fn (array $row) => $this->enrichIndexRow($row, $config['model'])),
        );

        return Inertia::render($config['page'], [
            'title' => $config['title'],
            'subtitle' => $config['subtitle'] ?? null,
            'createLabel' => $config['create_label'] ?? null,
            'resourceKey' => $this->resourceKey(),
            'routes' => [
                'store' => "{$config['route']}.store",
                'update' => "{$config['route']}.update",
                'destroy' => "{$config['route']}.destroy",
                'index' => "{$config['route']}.index",
            ],
            'columns' => $config['columns'],
            'fields' => $config['fields'],
            'items' => $paginator,
            'filters' => [
                'q' => $q,
                'status' => $status,
                'role' => $role,
            ],
            'filterOptions' => $config['filter_options'] ?? null,
            'filterLabel' => $config['filter_label'] ?? 'Κατάσταση',
            'toolbar' => $config['toolbar'] ?? [],
            'emptyMessage' => $config['empty_message'] ?? null,
            'sports' => $this->resourceKey() === 'coaches'
                ? $this->clubQuery(Sport::class, $request)->orderBy('name')->pluck('name')->values()->all()
                : [],
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  class-string  $modelClass
     * @return array<string, mixed>
     */
    protected function enrichIndexRow(array $row, string $modelClass): array
    {
        $key = $this->resourceKey();

        if ($key === 'trainings') {
            $starts = $row['starts_at'] ?? null;
            $ends = $row['ends_at'] ?? null;
            $startsDt = is_string($starts) ? Carbon::parse($starts) : null;
            $endsDt = is_string($ends) ? Carbon::parse($ends) : null;
            $meta = is_array($row['meta'] ?? null) ? $row['meta'] : [];
            $row['date_label'] = $startsDt?->locale('el')->translatedFormat('d M Y') ?? '—';
            $row['start_time'] = $startsDt?->format('H:i') ?? '—';
            $row['end_time'] = $endsDt?->format('H:i') ?? '—';
            $row['location'] = Training::locationLabel(
                is_string($row['title'] ?? null) ? $row['title'] : null,
                $meta,
            );
            $row['sport'] = $meta['sport'] ?? '—';
            $row['class_name'] = $meta['class_name'] ?? '—';
            $row['notes'] = $row['notes'] ?? '—';
        }

        if ($key === 'matches') {
            $meta = is_array($row['meta'] ?? null) ? $row['meta'] : [];
            $starts = $row['starts_at'] ?? null;
            $startsDt = null;
            // Prefer repaired starts_at (used for sort); fall back to legacy meta date/time.
            if (is_string($starts) && $starts !== '') {
                try {
                    $startsDt = Carbon::parse($starts);
                } catch (\Throwable) {
                    $startsDt = null;
                }
            }
            if ($startsDt === null) {
                $metaDate = trim((string) ($meta['date'] ?? ''));
                if ($metaDate !== '') {
                    $metaTime = trim((string) ($meta['time'] ?? $meta['startTime'] ?? '00:00'));
                    try {
                        $startsDt = Carbon::parse($metaDate.' '.$metaTime);
                    } catch (\Throwable) {
                        $startsDt = null;
                    }
                }
            }

            $homeAwayMap = [
                'home' => 'Εντός',
                'away' => 'Εκτός',
                'neutral' => 'Ουδέτερο',
            ];
            $statusLabels = [
                'scheduled' => 'Προγραμματισμένος',
                'played' => 'Ολοκληρώθηκε',
                'cancelled' => 'Ακυρωμένος',
                'postponed' => 'Αναβληθείς',
            ];

            $homeAway = trim((string) ($row['home_away'] ?? ''));
            $venue = trim((string) ($row['venue'] ?? ''));
            if ($homeAway === '' && in_array($venue, ['home', 'away', 'neutral'], true)) {
                $homeAway = $venue;
                $venue = '';
            }
            if ($venue === '') {
                $venue = trim((string) ($meta['location'] ?? ''));
            }

            $className = trim((string) ($row['class_name'] ?? $meta['class_name'] ?? ''));
            if ($className === '' && ! empty($row['academy_class_id'])) {
                $className = (string) (AcademyClass::query()
                    ->withoutGlobalScopes()
                    ->whereKey($row['academy_class_id'])
                    ->value('name') ?? '');
            }

            $opponent = trim((string) ($row['opponent'] ?? ''));
            $sport = trim((string) ($meta['sport'] ?? $row['sport'] ?? ''));
            $row['sport'] = $sport;
            $row['opponent_label'] = $sport !== '' && $opponent !== ''
                ? $opponent."\n".$sport
                : ($opponent !== '' ? $opponent : '—');

            $row['date_label'] = $startsDt
                ? $startsDt->locale('el')->translatedFormat('d M Y')
                    .($startsDt->format('H:i') !== '00:00' ? ' - '.$startsDt->format('H:i') : '')
                : '—';
            $row['class_name'] = $className !== '' ? $className : '—';
            $row['home_away_label'] = $homeAwayMap[$homeAway] ?? ($homeAway !== '' ? $homeAway : '—');
            $row['status_label'] = $statusLabels[$row['status'] ?? ''] ?? ($row['status'] ?: '—');
            $row['venue'] = $venue !== '' ? $venue : '—';
            $row['home_away'] = $homeAway !== '' ? $homeAway : ($row['home_away'] ?? null);
            $row['notes'] = $meta['notes'] ?? ($row['notes'] ?? '');
        }

        if ($key === 'warehouse') {
            $meta = is_array($row['meta'] ?? null) ? $row['meta'] : [];
            $stock = (int) ($row['stock_qty'] ?? 0);
            $row['barcode'] = $meta['barcode'] ?? '—';
            $row['brand'] = $meta['brand'] ?? '—';
            $row['category'] = $meta['category'] ?? '—';
            $row['size_color'] = $meta['size_color'] ?? ($meta['size'] ?? '—');
            $row['imports'] = $meta['imports'] ?? 0;
            $row['exports'] = $meta['exports'] ?? 0;
            $row['available'] = $stock;
        }

        if ($key === 'protocol') {
            $meta = is_array($row['meta'] ?? null) ? $row['meta'] : [];
            $row['direction_label'] = ($row['direction'] ?? '') === 'out' ? 'Εξερχόμενο' : (($row['direction'] ?? '') === 'in' ? 'Εισερχόμενο' : '—');
            $row['sport'] = $meta['sport'] ?? '—';
            $row['party'] = $meta['party'] ?? ($meta['sender'] ?? '—');
            $row['file_label'] = $meta['file'] ?? '—';
            $row['status_label'] = $meta['status'] ?? '—';
        }

        if (in_array($key, ['coaches', 'staff', 'members'], true)) {
            $meta = is_array($row['meta'] ?? null) ? $row['meta'] : [];
            $row['photo_url'] = $this->publicStorageUrl(
                $row['photo_url'] ?? ($meta['photo_url'] ?? $meta['photoUrl'] ?? null),
            );
        }

        if ($key === 'coaches') {
            $meta = is_array($row['meta'] ?? null) ? $row['meta'] : [];
            $row['license_starts_at'] = $meta['license_starts_at'] ?? $meta['licenseStartsAt'] ?? null;
            $row['license_expires_at'] = $meta['license_expires_at'] ?? $meta['licenseExpiresAt'] ?? null;
            $row['license_file_url'] = $this->publicStorageUrl(
                $meta['license_file'] ?? $meta['licenseFile'] ?? null,
            );
            $row['first_aid_starts_at'] = $meta['first_aid_starts_at'] ?? $meta['firstAidStartsAt'] ?? null;
            $row['first_aid_expires_at'] = $meta['first_aid_expires_at']
                ?? $meta['first_aid']
                ?? $meta['firstAidExpiresAt']
                ?? null;
            $row['first_aid_file_url'] = $this->publicStorageUrl(
                $meta['first_aid_file'] ?? $meta['firstAidFile'] ?? null,
            );
            $row['first_aid'] = $row['first_aid_expires_at'];
        }

        return $row;
    }

    private function publicStorageUrl(mixed $path): ?string
    {
        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        $value = trim($path);
        if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://') || str_starts_with($value, '/')) {
            return $value;
        }

        return Storage::disk('public')->url($value);
    }

    public function store(Request $request): RedirectResponse
    {
        FamilyRoleAccess::denyWrites($request);

        $config = $this->config();
        $validated = $request->validate($config['rules']);
        $validated = $this->normalizeBooleans($validated, $config['fields']);

        if ($this->resourceKey() === 'matches') {
            $validated = $this->packMatchMeta($validated);
        }

        if ($this->resourceKey() === 'trainings' && empty($validated['title'])) {
            $validated['title'] = 'Προπόνηση';
        }

        $this->clubResourceStore($request, $config['model'], $validated);

        return $this->redirectToIndex($config['route'], 'Η εγγραφή δημιουργήθηκε.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        FamilyRoleAccess::denyWrites($request);

        $config = $this->config();
        $validated = $request->validate($config['rules']);
        $validated = $this->normalizeBooleans($validated, $config['fields']);

        if ($this->resourceKey() === 'matches') {
            $record = $this->clubQuery($config['model'], $request)->findOrFail($id);
            $validated = $this->packMatchMeta($validated, is_array($record->meta) ? $record->meta : []);
        }

        if ($this->resourceKey() === 'trainings' && empty($validated['title'])) {
            $validated['title'] = 'Προπόνηση';
        }

        $this->clubResourceUpdate($request, $config['model'], $id, $validated);

        return $this->redirectToIndex($config['route'], 'Η εγγραφή ενημερώθηκε.');
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        FamilyRoleAccess::denyWrites($request);

        $config = $this->config();

        $this->clubResourceDestroy($request, $config['model'], $id);

        return $this->redirectToIndex($config['route'], 'Η εγγραφή διαγράφηκε.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  list<array{name: string, type?: string}>  $fields
     * @return array<string, mixed>
     */
    protected function normalizeBooleans(array $validated, array $fields): array
    {
        foreach ($fields as $field) {
            if (($field['type'] ?? 'text') === 'checkbox') {
                $name = $field['name'];
                $validated[$name] = filter_var($validated[$name] ?? false, FILTER_VALIDATE_BOOLEAN);
            }
        }

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>  $existingMeta
     * @return array<string, mixed>
     */
    private function packMatchMeta(array $validated, array $existingMeta = []): array
    {
        $meta = $existingMeta;
        foreach (['notes', 'sport'] as $key) {
            if (! array_key_exists($key, $validated)) {
                continue;
            }
            $value = $validated[$key];
            unset($validated[$key]);
            if ($value === null || $value === '') {
                unset($meta[$key]);
            } else {
                $meta[$key] = $value;
            }
        }

        if (! empty($validated['academy_class_id'])) {
            $className = AcademyClass::query()
                ->withoutGlobalScopes()
                ->whereKey($validated['academy_class_id'])
                ->value('name');
            if (is_string($className) && $className !== '') {
                $meta['class_name'] = $className;
            }
        }

        if (! empty($validated['venue'])) {
            $meta['location'] = $validated['venue'];
        }

        $validated['meta'] = $meta;

        return $validated;
    }
}
