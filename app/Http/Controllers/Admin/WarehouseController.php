<?php

namespace App\Http\Controllers\Admin;

use App\Models\StockMovement;
use App\Models\WarehouseProduct;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WarehouseController extends ClubResourceController
{
    private const CATEGORIES = ['ΡΟΥΧΙΣΜΟΣ', 'ΥΠΟΔΗΜΑΤΑ', 'ΕΞΟΠΛΙΣΜΟΣ', 'ΑΞΕΣΟΥΑΡ', 'ΑΛΛΟ'];

    protected function resourceKey(): string
    {
        return 'warehouse';
    }

    public function index(Request $request): Response
    {
        $response = parent::index($request);
        $clubId = $this->clubId($request);
        $products = WarehouseProduct::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->get();
        $since = now()->subDays(30);
        $movements = StockMovement::query()->withoutGlobalScopes()
            ->where('club_id', $clubId)
            ->where('created_at', '>=', $since)
            ->get();

        $low = $products->filter(function (WarehouseProduct $p) {
            return (int) $p->stock_qty <= (int) $p->low_stock_threshold;
        })->count();

        return $response->with([
            'summary' => [
                'products' => $products->count(),
                'stock' => (int) $products->sum('stock_qty'),
                'value' => round($products->sum(fn (WarehouseProduct $p) => (float) $p->unit_price * (int) $p->stock_qty), 2),
                'imports_30d' => (int) $movements->filter(fn (StockMovement $m) => (int) $m->quantity > 0)->sum('quantity'),
                'exports_30d' => abs((int) $movements->filter(fn (StockMovement $m) => (int) $m->quantity < 0)->sum('quantity')),
                'low_stock' => $low,
            ],
            'categories' => self::CATEGORIES,
            'brands' => $products->map(fn (WarehouseProduct $p) => is_array($p->meta) ? ($p->meta['brand'] ?? '') : '')
                ->filter()
                ->unique()
                ->values(),
            'recentMovements' => StockMovement::query()->withoutGlobalScopes()
                ->where('club_id', $clubId)
                ->latest()
                ->limit(40)
                ->get()
                ->map(fn (StockMovement $m) => [
                    'id' => $m->id,
                    'warehouse_product_id' => $m->warehouse_product_id,
                    'quantity' => (int) $m->quantity,
                    'reason' => $m->reason,
                    'created_at' => optional($m->created_at)->toDateTimeString(),
                ])
                ->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validatedProduct($request);
        $product = $this->clubResourceStore($request, WarehouseProduct::class, $payload);
        $initial = (int) ($payload['stock_qty'] ?? 0);
        if ($initial !== 0) {
            $this->recordMovement($request, $product->id, $initial, 'Αρχικό απόθεμα');
        }

        return $this->redirectToIndex('admin.warehouse', 'Το προϊόν αποθηκεύτηκε.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $payload = $this->validatedProduct($request, false);
        $this->clubResourceUpdate($request, WarehouseProduct::class, $id, $payload);

        return $this->redirectToIndex('admin.warehouse', 'Το προϊόν ενημερώθηκε.');
    }

    public function storeMovement(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_product_id' => ['required', 'uuid'],
            'type' => ['required', 'in:in,out,inventory'],
            'quantity' => ['required', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $product = $this->clubQuery(WarehouseProduct::class, $request)
            ->findOrFail($data['warehouse_product_id']);
        $qty = (int) $data['quantity'];
        $current = (int) $product->stock_qty;
        $delta = match ($data['type']) {
            'in' => $qty,
            'out' => -$qty,
            default => $qty - $current,
        };

        $product->stock_qty = max(0, $current + $delta);
        $product->save();

        $label = match ($data['type']) {
            'in' => 'Εισαγωγή (+)',
            'out' => 'Εξαγωγή / πώληση (−)',
            default => 'Απογραφή (ορισμός ποσότητας)',
        };
        $reason = $label;
        if (! empty($data['note'])) {
            $reason .= ' · '.$data['note'];
        }
        $this->recordMovement($request, $product->id, $delta, $reason);

        return back()->with('success', 'Η κίνηση αποθέματος καταχωρήθηκε.');
    }

    public function importCsv(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt'],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            return back()->with('error', 'Δεν ήταν δυνατή η ανάγνωση του αρχείου.');
        }

        $header = fgetcsv($handle) ?: [];
        $header = array_map(fn ($h) => Str::of((string) $h)->lower()->trim()->toString(), $header);
        $created = 0;
        while (($row = fgetcsv($handle)) !== false) {
            $mapped = [];
            foreach ($header as $i => $key) {
                $mapped[$key] = $row[$i] ?? '';
            }
            $name = trim((string) ($mapped['name'] ?? $mapped['όνομα'] ?? $mapped['ονομα'] ?? ''));
            if ($name === '') {
                continue;
            }
            $qty = (int) ($mapped['stockqty'] ?? $mapped['stock'] ?? $mapped['απόθεμα'] ?? 0);
            $this->clubResourceStore($request, WarehouseProduct::class, [
                'name' => $name,
                'sku' => trim((string) ($mapped['sku'] ?? $mapped['κωδικός'] ?? '')) ?: null,
                'stock_qty' => $qty,
                'low_stock_threshold' => (int) ($mapped['minstock'] ?? $mapped['min_stock'] ?? 5),
                'unit_price' => (float) ($mapped['costprice'] ?? $mapped['cost'] ?? 0),
                'meta' => [
                    'barcode' => $mapped['barcode'] ?? '',
                    'brand' => $mapped['brand'] ?? '',
                    'category' => $mapped['category'] ?? '',
                    'size' => $mapped['size'] ?? '',
                    'color' => $mapped['color'] ?? '',
                    'sale_price' => (float) ($mapped['saleprice'] ?? $mapped['sale_price'] ?? 0),
                ],
            ]);
            $created++;
        }
        fclose($handle);

        return back()->with('success', "Εισήχθησαν {$created} προϊόντα.");
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $products = $this->clubQuery(WarehouseProduct::class, $request)->orderBy('name')->get();

        return response()->streamDownload(function () use ($products) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['sku', 'barcode', 'name', 'brand', 'category', 'size', 'color', 'stockQty', 'minStock', 'costPrice', 'salePrice']);
            foreach ($products as $product) {
                $meta = is_array($product->meta) ? $product->meta : [];
                fputcsv($out, [
                    $product->sku,
                    $meta['barcode'] ?? '',
                    $product->name,
                    $meta['brand'] ?? '',
                    $meta['category'] ?? '',
                    $meta['size'] ?? '',
                    $meta['color'] ?? '',
                    $product->stock_qty,
                    $product->low_stock_threshold,
                    $product->unit_price,
                    $meta['sale_price'] ?? '',
                ]);
            }
            fclose($out);
        }, 'warehouse.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedProduct(Request $request, bool $creating = true): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'sku' => ['nullable', 'string', 'max:80'],
            'stock_qty' => ['nullable', 'integer', 'min:0'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'category' => ['nullable', 'string', 'max:80'],
            'barcode' => ['nullable', 'string', 'max:80'],
            'brand' => ['nullable', 'string', 'max:120'],
            'sale_price' => ['nullable', 'numeric', 'min:0'],
            'size' => ['nullable', 'string', 'max:40'],
            'color' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $payload = [
            'name' => $data['name'],
            'sku' => $data['sku'] ?? null,
            'low_stock_threshold' => $data['low_stock_threshold'] ?? 5,
            'unit_price' => $data['unit_price'] ?? 0,
            'meta' => [
                'category' => $data['category'] ?? '',
                'barcode' => $data['barcode'] ?? '',
                'brand' => $data['brand'] ?? '',
                'sale_price' => $data['sale_price'] ?? 0,
                'size' => $data['size'] ?? '',
                'color' => $data['color'] ?? '',
                'notes' => $data['notes'] ?? '',
                'size_color' => trim(($data['size'] ?? '').' / '.($data['color'] ?? ''), ' /'),
            ],
        ];

        if ($creating) {
            $payload['stock_qty'] = $data['stock_qty'] ?? 0;
        } elseif (array_key_exists('stock_qty', $data)) {
            $payload['stock_qty'] = $data['stock_qty'];
        }

        return $payload;
    }

    private function recordMovement(Request $request, string $productId, int $quantity, string $reason): void
    {
        StockMovement::query()->withoutGlobalScopes()->create([
            'id' => (string) Str::uuid(),
            'club_id' => $this->clubId($request),
            'warehouse_product_id' => $productId,
            'quantity' => $quantity,
            'reason' => $reason,
        ]);
    }
}
