<?php

namespace App\Http\Controllers\Admin;

use App\Models\PartnerBusiness;
use App\Models\PartnerOffer;
use App\Support\FamilyRoleAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Response;

class PartnerController extends ClubResourceController
{
    protected function resourceKey(): string
    {
        return 'partners';
    }

    public function index(Request $request): Response
    {
        $response = parent::index($request)->with([
            'familyReadOnly' => FamilyRoleAccess::isFamily($request),
        ]);
        $clubId = $this->clubId($request);
        $offers = PartnerOffer::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->latest()
            ->get()
            ->groupBy('partner_business_id');

        $partners = $this->clubQuery(PartnerBusiness::class, $request)
            ->latest()
            ->get()
            ->map(function (PartnerBusiness $row) use ($offers) {
                $meta = is_array($row->meta) ? $row->meta : [];
                $offerRows = ($offers->get($row->id) ?? collect())->map(function (PartnerOffer $offer) {
                    $decoded = json_decode((string) $offer->description, true);
                    $extra = is_array($decoded) ? $decoded : ['terms' => $offer->description];

                    return [
                        'id' => $offer->id,
                        'title' => $offer->title,
                        'discount' => $extra['discount'] ?? '',
                        'terms' => $extra['terms'] ?? ($offer->description ?? ''),
                    ];
                })->values();

                return [
                    'id' => $row->id,
                    'name' => $row->name,
                    'contact' => $row->contact,
                    'category' => $meta['category'] ?? '',
                    'address' => $meta['address'] ?? '',
                    'url' => $meta['url'] ?? '',
                    'status' => $meta['status'] ?? 'active',
                    'favorite' => (bool) ($meta['favorite'] ?? false),
                    'offers' => $offerRows,
                    'created_at' => optional($row->created_at)->toIso8601String(),
                ];
            })
            ->values();

        return $response->with([
            'partners' => $partners,
            'categories' => $partners->pluck('category')->filter()->unique()->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        FamilyRoleAccess::denyWrites($request);

        $payload = $this->validatedPartner($request);
        $this->clubResourceStore($request, PartnerBusiness::class, $payload);

        return $this->redirectToIndex('admin.partners', 'Ο συνεργάτης αποθηκεύτηκε.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        FamilyRoleAccess::denyWrites($request);

        $payload = $this->validatedPartner($request);
        $record = $this->clubQuery(PartnerBusiness::class, $request)->findOrFail($id);
        $existing = is_array($record->meta) ? $record->meta : [];
        $payload['meta'] = array_merge($existing, $payload['meta']);
        $this->clubResourceUpdate($request, PartnerBusiness::class, $id, $payload);

        return $this->redirectToIndex('admin.partners', 'Ο συνεργάτης ενημερώθηκε.');
    }

    public function storeOffer(Request $request, string $id): RedirectResponse
    {
        FamilyRoleAccess::denyWrites($request);

        $this->clubQuery(PartnerBusiness::class, $request)->findOrFail($id);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'discount' => ['nullable', 'string', 'max:80'],
            'terms' => ['nullable', 'string', 'max:2000'],
        ]);

        PartnerOffer::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $this->clubId($request),
            'partner_business_id' => $id,
            'title' => $data['title'],
            'description' => json_encode([
                'discount' => $data['discount'] ?? '',
                'terms' => $data['terms'] ?? '',
            ], JSON_UNESCAPED_UNICODE),
        ]);

        return back()->with('success', 'Η προσφορά αποθηκεύτηκε.');
    }

    public function toggleFavorite(Request $request, string $id): RedirectResponse
    {
        FamilyRoleAccess::denyWrites($request);

        $partner = $this->clubQuery(PartnerBusiness::class, $request)->findOrFail($id);
        $meta = is_array($partner->meta) ? $partner->meta : [];
        $meta['favorite'] = ! (bool) ($meta['favorite'] ?? false);
        $partner->meta = $meta;
        $partner->save();

        return back()->with('success', $meta['favorite'] ? 'Προστέθηκε στα αγαπημένα.' : 'Αφαιρέθηκε από τα αγαπημένα.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedPartner(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'contact' => ['nullable', 'string', 'max:200'],
            'category' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'url' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $contact = $data['contact'] ?? trim(implode(' · ', array_filter([
            $data['category'] ?? '',
            $data['address'] ?? '',
            $data['url'] ?? '',
        ])));

        return [
            'name' => $data['name'],
            'contact' => $contact,
            'meta' => [
                'category' => $data['category'] ?? '',
                'address' => $data['address'] ?? '',
                'url' => $data['url'] ?? '',
                'status' => $data['status'] ?? 'active',
            ],
        ];
    }
}
