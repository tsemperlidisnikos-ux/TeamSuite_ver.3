import Modal from '@/Components/Modal';
import { recordActivityView } from '@/lib/recordActivityView';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const field =
    'w-full rounded-md border border-ts-border bg-ts-surface px-2 py-1.5 text-sm text-ts-fg';
const btnPrimary =
    'rounded-md bg-ts-accent px-3 py-1.5 text-sm text-ts-accent-fg hover:bg-ts-accent-hover';
const btnSecondary =
    'rounded-md border border-ts-border px-3 py-1.5 text-sm hover:bg-ts-hover';

function initials(name) {
    return String(name || '')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase() || '')
        .join('');
}

export default function Index({
    title = 'Συμβεβλημένες Επιχειρήσεις',
    subtitle = 'Αποκλειστικές προσφορές και προνόμια για τα μέλη του συλλόγου μας.',
    partners = [],
    categories = [],
    routes,
    emptyMessage = 'Δεν υπάρχουν συνεργάτες ακόμη.',
    familyReadOnly = false,
}) {
    const flash = usePage().props.flash;
    const [tab, setTab] = useState('all');
    const [category, setCategory] = useState('');
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [offerFor, setOfferFor] = useState(null);
    const [viewOffer, setViewOffer] = useState(null);
    const form = useForm({
        name: '',
        category: '',
        address: '',
        url: '',
        status: 'active',
    });
    const offerForm = useForm({ title: '', discount: '', terms: '' });

    const filtered = useMemo(() => {
        let rows = partners;
        if (category) rows = rows.filter((r) => r.category === category);
        if (tab === 'offers') rows = rows.filter((r) => (r.offers || []).length > 0);
        if (tab === 'recent') rows = [...rows].slice(0, 6);
        return rows;
    }, [partners, tab, category]);

    const openCreate = () => {
        setEditing(null);
        form.setData({ name: '', category: '', address: '', url: '', status: 'active' });
        setFormOpen(true);
    };

    const openEdit = (row) => {
        setEditing(row);
        form.setData({
            name: row.name || '',
            category: row.category || '',
            address: row.address || '',
            url: row.url || '',
            status: row.status || 'active',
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
                    <p className="text-sm text-ts-muted">{subtitle}</p>
                </div>
                {!familyReadOnly ? (
                <button type="button" className={btnPrimary} onClick={openCreate}>
                    + Νέος συνεργάτης
                </button>
                ) : null}
            </div>

            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div className="flex gap-1 border-b border-ts-border">
                    {[
                        ['all', 'Όλες'],
                        ['offers', 'Προσφορές'],
                        ['recent', 'Πρόσφατα'],
                    ].map(([id, label]) => (
                        <button
                            key={id}
                            type="button"
                            onClick={() => {
                                setTab(id);
                                recordActivityView('συμβεβλημένες επιχειρήσεις', label);
                            }}
                            className={`px-3 py-2 text-sm ${
                                tab === id ? 'border-b-2 border-ts-accent font-medium text-ts-accent' : 'text-ts-muted hover:text-ts-fg'
                            }`}
                        >
                            {label}
                        </button>
                    ))}
                </div>
                <select className={field} value={category} onChange={(e) => setCategory(e.target.value)} aria-label="Κατηγορία">
                    <option value="">Όλες οι κατηγορίες</option>
                    {categories.map((c) => (
                        <option key={c} value={c}>
                            {c}
                        </option>
                    ))}
                </select>
            </div>

            {!filtered.length ? (
                <p className="rounded-lg border border-ts-border bg-ts-surface px-4 py-8 text-center text-sm text-ts-muted">{emptyMessage}</p>
            ) : (
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {filtered.map((row) => {
                        const offer = row.offers?.[0];
                        return (
                            <article key={row.id} className="rounded-lg border border-ts-border bg-ts-surface p-4">
                                <div className="mb-2 flex items-start justify-between gap-2">
                                    <div className="flex items-center gap-2">
                                        <span className="flex h-9 w-9 items-center justify-center rounded bg-slate-100 text-xs font-semibold text-ts-muted">
                                            {initials(row.name)}
                                        </span>
                                        <div>
                                            <p className="text-[10px] font-semibold uppercase tracking-wide text-ts-muted">
                                                {row.category || 'ΣΥΝΕΡΓΑΤΗΣ'}
                                            </p>
                                            <h3 className="font-semibold text-ts-fg">{row.name}</h3>
                                        </div>
                                    </div>
                                    {!familyReadOnly ? (
                                    <button
                                        type="button"
                                        className={row.favorite ? 'text-amber-500' : 'text-ts-muted'}
                                        aria-label="Αγαπημένο"
                                        onClick={() => router.post(route('admin.partners.favorite', row.id))}
                                    >
                                        ★
                                    </button>
                                    ) : null}
                                </div>
                                <div className="rounded-md bg-sky-50 px-3 py-2 text-sm text-sky-900">
                                    <p>{offer?.title || 'Προσφορά για μέλη'}</p>
                                    <p className="text-xs text-sky-700/80">{offer?.discount || 'Ισχύει για όλα τα μέλη'}</p>
                                </div>
                                <div className="mt-3 flex flex-wrap gap-3 text-sm">
                                    <button type="button" className="text-amber-700" onClick={() => setViewOffer(offer || { title: 'Καμία προσφορά' })}>
                                        Προβολή προσφοράς →
                                    </button>
                                    {!familyReadOnly ? (
                                    <>
                                    <button type="button" className="text-ts-accent" onClick={() => { setOfferFor(row); offerForm.reset(); }}>
                                        Προσφορά συνεργάτη
                                    </button>
                                    <button type="button" className="text-ts-muted" onClick={() => openEdit(row)}>
                                        Επεξεργασία
                                    </button>
                                    <button
                                        type="button"
                                        className="text-rose-600"
                                        onClick={() => {
                                            if (confirm('Διαγραφή συνεργάτη;')) router.delete(route(routes.destroy, row.id));
                                        }}
                                    >
                                        Διαγραφή
                                    </button>
                                    </>
                                    ) : null}
                                </div>
                            </article>
                        );
                    })}
                </div>
            )}

            <Modal show={formOpen} onClose={() => setFormOpen(false)}>
                <form
                    className="space-y-3 p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        const options = { onSuccess: () => setFormOpen(false) };
                        if (editing) form.patch(route(routes.update, editing.id), options);
                        else form.post(route(routes.store), options);
                    }}
                >
                    <h3 className="text-base font-semibold">{editing ? 'Επεξεργασία συνεργάτη' : 'Νέος συνεργάτης'}</h3>
                    <label className="block text-xs text-ts-muted">
                        Όνομα
                        <input required className={`mt-1 ${field}`} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    </label>
                    <label className="block text-xs text-ts-muted">
                        Κατηγορία
                        <input className={`mt-1 ${field}`} value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} />
                    </label>
                    <label className="block text-xs text-ts-muted">
                        Διεύθυνση
                        <input className={`mt-1 ${field}`} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} />
                    </label>
                    <label className="block text-xs text-ts-muted">
                        URL
                        <input className={`mt-1 ${field}`} value={form.data.url} onChange={(e) => form.setData('url', e.target.value)} />
                    </label>
                    <label className="block text-xs text-ts-muted">
                        Κατάσταση
                        <select className={`mt-1 ${field}`} value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                            <option value="active">Ενεργός</option>
                            <option value="inactive">Ανενεργός</option>
                        </select>
                    </label>
                    <div className="flex justify-end gap-2">
                        <button type="button" className={btnSecondary} onClick={() => setFormOpen(false)}>
                            Άκυρο
                        </button>
                        <button type="submit" className={btnPrimary}>
                            Αποθήκευση
                        </button>
                    </div>
                </form>
            </Modal>

            <Modal show={!!offerFor} onClose={() => setOfferFor(null)}>
                <form
                    className="space-y-3 p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        offerForm.post(route('admin.partners.offers.store', offerFor.id), {
                            onSuccess: () => setOfferFor(null),
                        });
                    }}
                >
                    <h3 className="text-base font-semibold">Προσφορά συνεργάτη</h3>
                    <label className="block text-xs text-ts-muted">
                        Τίτλος προσφοράς
                        <input required className={`mt-1 ${field}`} value={offerForm.data.title} onChange={(e) => offerForm.setData('title', e.target.value)} />
                    </label>
                    <label className="block text-xs text-ts-muted">
                        Έκπτωση
                        <input className={`mt-1 ${field}`} value={offerForm.data.discount} onChange={(e) => offerForm.setData('discount', e.target.value)} />
                    </label>
                    <label className="block text-xs text-ts-muted">
                        Όροι
                        <textarea className={`mt-1 ${field}`} value={offerForm.data.terms} onChange={(e) => offerForm.setData('terms', e.target.value)} />
                    </label>
                    <div className="flex justify-end gap-2">
                        <button type="button" className={btnSecondary} onClick={() => setOfferFor(null)}>
                            Άκυρο
                        </button>
                        <button type="submit" className={btnPrimary}>
                            Αποθήκευση
                        </button>
                    </div>
                </form>
            </Modal>

            <Modal show={!!viewOffer} onClose={() => setViewOffer(null)}>
                <div className="space-y-2 p-4">
                    <h3 className="text-base font-semibold">{viewOffer?.title}</h3>
                    <p className="text-sm">{viewOffer?.discount}</p>
                    <p className="text-sm text-ts-muted">{viewOffer?.terms}</p>
                    <button type="button" className={btnSecondary} onClick={() => setViewOffer(null)}>
                        Κλείσιμο
                    </button>
                </div>
            </Modal>
        </AdminLayout>
    );
}
