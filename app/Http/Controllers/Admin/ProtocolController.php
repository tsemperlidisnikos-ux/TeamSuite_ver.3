<?php

namespace App\Http\Controllers\Admin;

use App\Models\DocumentProtocolEntry;
use App\Models\Sport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Response;

class ProtocolController extends ClubResourceController
{
    protected function resourceKey(): string
    {
        return 'protocol';
    }

    public function index(Request $request): Response
    {
        $response = parent::index($request);
        $clubId = $this->clubId($request);
        $next = (int) DocumentProtocolEntry::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->max('protocol_number') + 1;

        return $response->with([
            'sports' => Sport::query()->withoutGlobalScopes()
                ->where('club_id', $clubId)
                ->orderBy('name')
                ->pluck('name')
                ->values(),
            'nextProtocolNumber' => max(1, $next),
            'entries' => $this->clubQuery(DocumentProtocolEntry::class, $request)
                ->orderByDesc('protocol_number')
                ->get()
                ->map(function (DocumentProtocolEntry $row) {
                    $meta = is_array($row->meta) ? $row->meta : [];
                    $file = $meta['file'] ?? '';
                    $fileUrl = is_string($file) && $file !== ''
                        ? (str_starts_with($file, 'http') || str_starts_with($file, '/')
                            ? $file
                            : Storage::disk('public')->url($file))
                        : null;

                    return [
                        'id' => $row->id,
                        'protocol_number' => $row->protocol_number,
                        'direction' => $row->direction,
                        'direction_label' => $row->direction === 'out' ? 'Εξερχόμενο' : 'Εισερχόμενο',
                        'sport' => $meta['sport'] ?? '',
                        'document_date' => optional($row->document_date)->format('Y-m-d'),
                        'subject' => $row->subject,
                        'party' => $meta['party'] ?? '',
                        'notes' => $meta['notes'] ?? '',
                        'file' => $file,
                        'file_url' => $fileUrl,
                        'status' => $meta['status'] ?? 'recorded',
                        'status_label' => match ($meta['status'] ?? 'recorded') {
                            'pending' => 'Εκκρεμές',
                            'archived' => 'Αρχειοθετημένο',
                            default => 'Καταχωρημένο',
                        },
                    ];
                })
                ->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validatedEntry($request);
        $this->clubResourceStore($request, DocumentProtocolEntry::class, $payload);

        return $this->redirectToIndex('admin.protocol', 'Το έγγραφο καταχωρήθηκε.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $payload = $this->validatedEntry($request, $id);
        $this->clubResourceUpdate($request, DocumentProtocolEntry::class, $id, $payload);

        return $this->redirectToIndex('admin.protocol', 'Το έγγραφο ενημερώθηκε.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedEntry(Request $request, ?string $id = null): array
    {
        $clubId = $this->clubId($request);
        $data = $request->validate([
            'protocol_number' => [
                'required',
                'integer',
                'min:1',
                Rule::unique('document_protocol_entries', 'protocol_number')
                    ->where(fn ($q) => $q->where('club_id', $clubId)->whereNull('deleted_at'))
                    ->ignore($id),
            ],
            'direction' => ['required', 'in:in,out'],
            'subject' => ['required', 'string', 'max:255'],
            'document_date' => ['nullable', 'date'],
            'sport' => ['nullable', 'string', 'max:120'],
            'party' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', 'in:recorded,pending,archived'],
            'file' => ['nullable', 'file', 'max:8192'],
        ]);

        $meta = [
            'sport' => $data['sport'] ?? '',
            'party' => $data['party'] ?? '',
            'notes' => $data['notes'] ?? '',
            'status' => $data['status'] ?? 'recorded',
        ];

        if ($id) {
            $existing = $this->clubQuery(DocumentProtocolEntry::class, $request)->findOrFail($id);
            $existingMeta = is_array($existing->meta) ? $existing->meta : [];
            $meta['file'] = $existingMeta['file'] ?? '';
        }

        if ($request->hasFile('file')) {
            $meta['file'] = $request->file('file')->store('protocol', 'public');
        }

        return [
            'protocol_number' => $data['protocol_number'],
            'direction' => $data['direction'],
            'subject' => $data['subject'],
            'document_date' => $data['document_date'] ?? now()->toDateString(),
            'meta' => $meta,
        ];
    }
}
