import Modal from '@/Components/Modal';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const field =
    'w-full rounded-md border border-ts-border bg-ts-surface px-2 py-1.5 text-sm text-ts-fg';
const btnPrimary =
    'rounded-md bg-ts-accent px-3 py-1.5 text-sm font-medium text-ts-accent-fg hover:bg-ts-accent-hover';
const btnSecondary =
    'rounded-md border border-ts-border bg-ts-surface px-3 py-1.5 text-sm text-ts-fg hover:bg-ts-hover';

const emptyForm = {
    name: '',
    category: '',
    sku: '',
    barcode: '',
    brand: '',
    sale_price: '',
    unit_price: '',
    stock_qty: 0,
    low_stock_threshold: 5,
    size: '',
    color: '',
    notes: '',
};

export default function Index({
    title = 'Αποθήκη',
    subtitle,
    items,
    routes,
    summary = {},
    categories = [],
    brands = [],
}) {
    const flash = usePage().props.flash;
    const rows = items?.data ?? [];
    const [q, setQ] = useState('');
    const [category, setCategory] = useState('');
    const [brand, setBrand] = useState('');
    const [stockStatus, setStockStatus] = useState('');
    const [pageSize, setPageSize] = useState(25);
    const [page, setPage] = useState(1);
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [moveOpen, setMoveOpen] = useState(false);
    const form = useForm({ ...emptyForm });
    const move = useForm({ warehouse_product_id: '', type: 'in', quantity: 1, note: '' });
    const importForm = useForm({ file: null });

    const filtered = useMemo(() => {
        return rows.filter((row) => {
            const meta = row.meta || {};
            const hay = `${row.name || ''} ${row.sku || ''} ${meta.barcode || row.barcode || ''}`.toLowerCase();
            if (q && !hay.includes(q.toLowerCase())) return false;
            if (category && (meta.category || row.category) !== category) return false;
            if (brand && (meta.brand || row.brand) !== brand) return false;
            const stock = Number(row.stock_qty || 0);
            const min = Number(row.low_stock_threshold || 0);
            if (stockStatus === 'ok' && stock <= min) return false;
            if (stockStatus === 'low' && stock > min) return false;
            return true;
        });
    }, [rows, q, category, brand, stockStatus]);

    const paged = filtered.slice((page - 1) * pageSize, page * pageSize);
    const lowCount = summary.low_stock || 0;

    const openCreate = () => {
        setEditing(null);
        form.setData({ ...emptyForm });
        setFormOpen(true);
    };

    const openEdit = (row) => {
        const meta = row.meta || {};
        setEditing(row);
        form.setData({
            name: row.name || '',
            category: meta.category || row.category || '',
            sku: row.sku || '',
            barcode: meta.barcode || (row.barcode === '—' ? '' : row.barcode) || '',
            brand: meta.brand || (row.brand === '—' ? '' : row.brand) || '',
            sale_price: meta.sale_price ?? '',
            unit_price: row.unit_price ?? '',
            stock_qty: row.stock_qty ?? 0,
            low_stock_threshold: row.low_stock_threshold ?? 5,
            size: meta.size || '',
            color: meta.color || '',
            notes: meta.notes || '',
        });
        setFormOpen(true);
    };

    return (
        <AdminLayout title={title}>
            <Head title={title} />
            {flash?.success && (
                <div className="mb-4 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">
                    {flash.success}
                </div>
            )}

            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="text-xl font-semibold text-ts-fg">{title}</h2>
                    {subtitle && <p className="text-sm text-ts-muted">{subtitle}</p>}
                </div>
                <div className="flex flex-wrap gap-2">
                    <a href={route('admin.warehouse.export')} className={btnSecondary}>
                        Εξαγωγή
                    </a>
                    <label className={`${btnSecondary} cursor-pointer`}>
                        Εισαγωγή
                        <input
                            type="file"
                            accept=".csv,text/csv"
                            className="hidden"
                            onChange={(e) => {
                                const file = e.target.files?.[0];
                                if (!file) return;
                                importForm.setData('file', file);
                                router.post(route('admin.warehouse.import'), { file }, { forceFormData: true });
                            }}
                        />
                    </label>
                    <button type="button" className={btnPrimary} onClick={openCreate}>
                        Νέο προϊόν
                    </button>
                </div>
            </div>

            <div className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
                {[
                    ['Σύνολο προϊόντων', summary.products],
                    ['Σύνολο αποθέματος', summary.stock],
                    ['Αξία αποθέματος', summary.value],
                    ['Εισαγωγές (30ημ.)', summary.imports_30d],
                    ['Εξαγωγές (30ημ.)', summary.exports_30d],
                    ['Χαμηλό απόθεμα', summary.low_stock],
                ].map(([label, value]) => (
                    <div key={label} className="rounded-lg border border-ts-border bg-ts-surface p-3">
                        <div className="text-xs text-ts-muted">{label}</div>
                        <div className="text-lg font-semibold text-ts-fg">{value ?? 0}</div>
                    </div>
                ))}
            </div>

            {lowCount > 0 && (
                <div className="mb-4 flex items-center justify-between rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                    <span>{lowCount} προϊόντα με χαμηλό απόθεμα.</span>
                    <button type="button" className={btnSecondary} onClick={() => setStockStatus('low')}>
                        Προβολή
                    </button>
                </div>
            )}

            <div className="mb-3 flex flex-wrap gap-2">
                <input className={`${field} max-w-xs`} placeholder="Αναζήτηση προϊόντων" value={q} onChange={(e) => setQ(e.target.value)} />
                <select className={`${field} max-w-[12rem]`} value={category} onChange={(e) => setCategory(e.target.value)}>
                    <option value="">Κατηγορία · Όλες</option>
                    {categories.map((c) => (
                        <option key={c} value={c}>
                            {c}
                        </option>
                    ))}
                </select>
                <select className={`${field} max-w-[12rem]`} value={brand} onChange={(e) => setBrand(e.target.value)}>
                    <option value="">Μάρκα · Όλες</option>
                    {brands.map((b) => (
                        <option key={b} value={b}>
                            {b}
                        </option>
                    ))}
                </select>
                <select className={`${field} max-w-[12rem]`} value={stockStatus} onChange={(e) => setStockStatus(e.target.value)}>
                    <option value="">Κατάσταση · Όλα</option>
                    <option value="ok">Επαρκές</option>
                    <option value="low">Χαμηλό απόθεμα</option>
                </select>
                <label className="flex items-center gap-2 text-sm text-ts-muted">
                    Ανά σελίδα
                    <select className={field} value={pageSize} onChange={(e) => { setPageSize(Number(e.target.value)); setPage(1); }}>
                        {[10, 25, 50, 100].map((n) => (
                            <option key={n} value={n}>
                                {n}
                            </option>
                        ))}
                    </select>
                </label>
            </div>

            <div className="overflow-x-auto rounded-lg border border-ts-border">
                <table className="min-w-full text-sm">
                    <thead className="bg-ts-surface-2 text-xs uppercase text-ts-muted">
                        <tr>
                            <th className="px-3 py-2 text-left">Κωδικός</th>
                            <th className="px-3 py-2 text-left">Barcode</th>
                            <th className="px-3 py-2 text-left">Όνομα προϊόντος</th>
                            <th className="px-3 py-2 text-left">Μάρκα</th>
                            <th className="px-3 py-2 text-left">Κατηγορία</th>
                            <th className="px-3 py-2 text-left">Μέγεθος / Χρώμα</th>
                            <th className="px-3 py-2 text-left">Απόθεμα</th>
                            <th className="px-3 py-2 text-left">Ελάχ. αποθ.</th>
                            <th className="px-3 py-2 text-left">Κόστος κτήσης</th>
                            <th className="px-3 py-2 text-left">Εισαγωγές</th>
                            <th className="px-3 py-2 text-left">Εξαγωγές</th>
                            <th className="px-3 py-2 text-left">Διαθέσιμο</th>
                            <th className="px-3 py-2 text-right">Ενέργειες</th>
                        </tr>
                    </thead>
                    <tbody>
                        {paged.map((row) => {
                            const meta = row.meta || {};
                            return (
                                <tr key={row.id} className="border-t border-ts-border">
                                    <td className="px-3 py-2">{row.sku || '—'}</td>
                                    <td className="px-3 py-2">{meta.barcode || row.barcode || '—'}</td>
                                    <td className="px-3 py-2">{row.name}</td>
                                    <td className="px-3 py-2">{meta.brand || row.brand || '—'}</td>
                                    <td className="px-3 py-2">{meta.category || row.category || '—'}</td>
                                    <td className="px-3 py-2">{meta.size_color || row.size_color || '—'}</td>
                                    <td className="px-3 py-2">{row.stock_qty}</td>
                                    <td className="px-3 py-2">{row.low_stock_threshold ?? '—'}</td>
                                    <td className="px-3 py-2">{row.unit_price ?? '—'}</td>
                                    <td className="px-3 py-2">{row.imports ?? 0}</td>
                                    <td className="px-3 py-2">{row.exports ?? 0}</td>
                                    <td className="px-3 py-2">{row.available ?? row.stock_qty}</td>
                                    <td className="px-3 py-2 text-right">
                                        <button
                                            type="button"
                                            className="mr-2 text-ts-accent"
                                            onClick={() => {
                                                move.setData({ warehouse_product_id: row.id, type: 'in', quantity: 1, note: '' });
                                                setMoveOpen(true);
                                            }}
                                        >
                                            Κίνηση αποθέματος
                                        </button>
                                        <button
                                            type="button"
                                            className="mr-2 text-ts-accent"
                                            onClick={() => {
                                                move.setData({ warehouse_product_id: row.id, type: 'in', quantity: 1, note: '' });
                                                setMoveOpen(true);
                                            }}
                                        >
                                            Εισαγωγή / Εξαγωγή
                                        </button>
                                        <button type="button" className="text-ts-muted" onClick={() => openEdit(row)}>
                                            Επεξεργασία
                                        </button>
                                    </td>
                                </tr>
                            );
                        })}
                        {!paged.length && (
                            <tr>
                                <td colSpan={13} className="px-3 py-8 text-center text-ts-muted">
                                    Δεν υπάρχουν προϊόντα με αυτά τα κριτήρια.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>

            <Modal show={formOpen} onClose={() => setFormOpen(false)} maxWidth="2xl">
                <form
                    className="grid gap-3 p-4 sm:grid-cols-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        const options = { onSuccess: () => setFormOpen(false) };
                        if (editing) form.patch(route(routes.update, editing.id), options);
                        else form.post(route(routes.store), options);
                    }}
                >
                    <h3 className="sm:col-span-2 text-base font-semibold">{editing ? 'Επεξεργασία προϊόντος' : 'Νέο προϊόν'}</h3>
                    {[
                        ['name', 'Όνομα', 'text'],
                        ['category', 'Κατηγορία', 'select'],
                        ['sku', 'SKU', 'text'],
                        ['barcode', 'Barcode', 'text'],
                        ['brand', 'Μάρκα', 'text'],
                        ['sale_price', 'Τιμή πώλησης', 'number'],
                        ['unit_price', 'Κόστος κτήσης', 'number'],
                        ['stock_qty', editing ? 'Απόθεμα' : 'Αρχικό απόθεμα', 'number'],
                        ['low_stock_threshold', 'Ελάχ. απόθεμα', 'number'],
                        ['size', 'Μέγεθος', 'text'],
                        ['color', 'Χρώμα', 'text'],
                    ].map(([key, label, type]) => (
                        <label key={key} className="text-xs text-ts-muted">
                            {label}
                            {type === 'select' ? (
                                <select className={`mt-1 ${field}`} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)}>
                                    <option value="">—</option>
                                    {categories.map((c) => (
                                        <option key={c} value={c}>
                                            {c}
                                        </option>
                                    ))}
                                </select>
                            ) : (
                                <input
                                    type={type}
                                    className={`mt-1 ${field}`}
                                    value={form.data[key]}
                                    onChange={(e) => form.setData(key, e.target.value)}
                                    required={key === 'name'}
                                />
                            )}
                        </label>
                    ))}
                    <label className="text-xs text-ts-muted sm:col-span-2">
                        Σημειώσεις
                        <textarea className={`mt-1 ${field}`} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                    </label>
                    <div className="sm:col-span-2 flex justify-end gap-2">
                        <button type="button" className={btnSecondary} onClick={() => setFormOpen(false)}>
                            Άκυρο
                        </button>
                        <button type="submit" className={btnPrimary}>
                            Αποθήκευση
                        </button>
                    </div>
                </form>
            </Modal>

            <Modal show={moveOpen} onClose={() => setMoveOpen(false)}>
                <form
                    className="space-y-3 p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        move.post(route('admin.warehouse.movements.store'), { onSuccess: () => setMoveOpen(false) });
                    }}
                >
                    <h3 className="text-base font-semibold">Κίνηση αποθέματος</h3>
                    <label className="block text-xs text-ts-muted">
                        Τύπος
                        <select className={`mt-1 ${field}`} value={move.data.type} onChange={(e) => move.setData('type', e.target.value)}>
                            <option value="in">Εισαγωγή (+)</option>
                            <option value="out">Εξαγωγή / πώληση (−)</option>
                            <option value="inventory">Απογραφή (ορισμός ποσότητας)</option>
                        </select>
                    </label>
                    <label className="block text-xs text-ts-muted">
                        Ποσότητα
                        <input type="number" min="0" className={`mt-1 ${field}`} value={move.data.quantity} onChange={(e) => move.setData('quantity', e.target.value)} />
                    </label>
                    <label className="block text-xs text-ts-muted">
                        Σημείωση
                        <input className={`mt-1 ${field}`} value={move.data.note} onChange={(e) => move.setData('note', e.target.value)} />
                    </label>
                    <div className="flex justify-end gap-2">
                        <button type="button" className={btnSecondary} onClick={() => setMoveOpen(false)}>
                            Άκυρο
                        </button>
                        <button type="submit" className={btnPrimary}>
                            Αποθήκευση
                        </button>
                    </div>
                </form>
            </Modal>
        </AdminLayout>
    );
}
