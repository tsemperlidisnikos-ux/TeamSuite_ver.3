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

export default function Index({
    title = 'Πρωτόκολλο Εγγράφων',
    entries = [],
    sports = [],
    nextProtocolNumber = 1,
    routes,
}) {
    const flash = usePage().props.flash;
    const [filtersOpen, setFiltersOpen] = useState(false);
    const [direction, setDirection] = useState('');
    const [sport, setSport] = useState('');
    const [status, setStatus] = useState('');
    const [dateFrom, setDateFrom] = useState('');
    const [dateTo, setDateTo] = useState('');
    const [q, setQ] = useState('');
    const [pageSize, setPageSize] = useState(25);
    const [page, setPage] = useState(1);
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const form = useForm({
        protocol_number: nextProtocolNumber,
        direction: 'in',
        sport: '',
        subject: '',
        party: '',
        notes: '',
        document_date: new Date().toISOString().slice(0, 10),
        status: 'recorded',
        file: null,
    });

    const filtered = useMemo(() => {
        return entries.filter((row) => {
            if (direction && row.direction !== direction) return false;
            if (sport && row.sport !== sport) return false;
            if (status && row.status !== status) return false;
            if (dateFrom && row.document_date && row.document_date < dateFrom) return false;
            if (dateTo && row.document_date && row.document_date > dateTo) return false;
            if (q) {
                const hay = `${row.protocol_number} ${row.subject} ${row.party}`.toLowerCase();
                if (!hay.includes(q.toLowerCase())) return false;
            }
            return true;
        });
    }, [entries, direction, sport, status, dateFrom, dateTo, q]);

    const paged = filtered.slice((page - 1) * pageSize, page * pageSize);
    const pages = Math.max(1, Math.ceil(filtered.length / pageSize));

    const openCreate = () => {
        setEditing(null);
        form.setData({
            protocol_number: nextProtocolNumber,
            direction: 'in',
            sport: '',
            subject: '',
            party: '',
            notes: '',
            document_date: new Date().toISOString().slice(0, 10),
            status: 'recorded',
            file: null,
        });
        setFormOpen(true);
    };

    const openEdit = (row) => {
        setEditing(row);
        form.setData({
            protocol_number: row.protocol_number,
            direction: row.direction,
            sport: row.sport || '',
            subject: row.subject || '',
            party: row.party || '',
            notes: row.notes || '',
            document_date: row.document_date || '',
            status: row.status || 'recorded',
            file: null,
        });
        setFormOpen(true);
    };

    const exportCsv = () => {
        const header = 'Αρ. Πρωτοκόλλου,Κατεύθυνση,Άθλημα,Ημερομηνία,Θέμα,Αποστολέας/Παραλήπτης,Αρχείο,Κατάσταση,Σημειώσεις';
        const lines = filtered.map((row) =>
            [row.protocol_number, row.direction_label, row.sport, row.document_date, row.subject, row.party, row.file, row.status_label, row.notes]
                .map((cell) => `"${String(cell ?? '').replace(/"/g, '""')}"`)
                .join(','),
        );
        const blob = new Blob([[header, ...lines].join('\n')], { type: 'text/csv;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'protocol.csv';
        a.click();
        URL.revokeObjectURL(url);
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
                    <p className="text-sm text-ts-muted">Μητρώο Εγγραφών</p>
                </div>
                <div className="flex gap-2">
                    <button type="button" className={btnSecondary} onClick={() => setFiltersOpen((v) => !v)}>
                        Φίλτρα
                    </button>
                    <button type="button" className={btnSecondary} onClick={exportCsv}>
                        Εξαγωγή
                    </button>
                    <button type="button" className={btnPrimary} onClick={openCreate}>
                        Καταχώρηση Εγγράφου
                    </button>
                </div>
            </div>

            {filtersOpen && (
                <div className="mb-4 grid gap-2 rounded-lg border border-ts-border bg-ts-surface p-3 sm:grid-cols-3">
                    <label className="text-xs text-ts-muted">
                        Κατεύθυνση
                        <select className={`mt-1 ${field}`} value={direction} onChange={(e) => setDirection(e.target.value)}>
                            <option value="">Όλες</option>
                            <option value="in">Εισερχόμενο</option>
                            <option value="out">Εξερχόμενο</option>
                        </select>
                    </label>
                    <label className="text-xs text-ts-muted">
                        Άθλημα
                        <select className={`mt-1 ${field}`} value={sport} onChange={(e) => setSport(e.target.value)}>
                            <option value="">Όλα</option>
                            {sports.map((s) => (
                                <option key={s} value={s}>
                                    {s}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-xs text-ts-muted">
                        Κατάσταση
                        <select className={`mt-1 ${field}`} value={status} onChange={(e) => setStatus(e.target.value)}>
                            <option value="">Όλες</option>
                            <option value="recorded">Καταχωρημένο</option>
                            <option value="pending">Εκκρεμές</option>
                            <option value="archived">Αρχειοθετημένο</option>
                        </select>
                    </label>
                    <label className="text-xs text-ts-muted">
                        Από ημερομηνία
                        <input type="date" className={`mt-1 ${field}`} value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} />
                    </label>
                    <label className="text-xs text-ts-muted">
                        Έως ημερομηνία
                        <input type="date" className={`mt-1 ${field}`} value={dateTo} onChange={(e) => setDateTo(e.target.value)} />
                    </label>
                    <div className="flex items-end gap-2">
                        <button type="button" className={btnPrimary} onClick={() => setPage(1)}>
                            Προβολή
                        </button>
                        <button
                            type="button"
                            className={btnSecondary}
                            onClick={() => {
                                setDirection('');
                                setSport('');
                                setStatus('');
                                setDateFrom('');
                                setDateTo('');
                            }}
                        >
                            Εκκαθάριση
                        </button>
                    </div>
                </div>
            )}

            <div className="mb-3 flex flex-wrap items-center gap-2">
                <input className={`${field} max-w-xs`} placeholder="Αναζήτηση" value={q} onChange={(e) => setQ(e.target.value)} />
                <label className="flex items-center gap-2 text-sm text-ts-muted">
                    Δείξε
                    <select
                        className={field}
                        value={pageSize}
                        onChange={(e) => {
                            setPageSize(Number(e.target.value));
                            setPage(1);
                        }}
                    >
                        {[10, 25, 50, 100].map((n) => (
                            <option key={n} value={n}>
                                {n}
                            </option>
                        ))}
                    </select>
                    εγγραφές
                </label>
            </div>

            <div className="overflow-x-auto rounded-lg border border-ts-border">
                <table className="min-w-full text-sm">
                    <thead className="bg-ts-surface-2 text-xs uppercase text-ts-muted">
                        <tr>
                            <th className="px-3 py-2 text-left">Αρ. Πρωτοκόλλου</th>
                            <th className="px-3 py-2 text-left">Κατεύθυνση</th>
                            <th className="px-3 py-2 text-left">Άθλημα</th>
                            <th className="px-3 py-2 text-left">Ημερομηνία</th>
                            <th className="px-3 py-2 text-left">Θέμα</th>
                            <th className="px-3 py-2 text-left">Αποστολέας/Παραλήπτης</th>
                            <th className="px-3 py-2 text-left">Αρχείο</th>
                            <th className="px-3 py-2 text-left">Κατάσταση</th>
                            <th className="px-3 py-2 text-right">Ενέργειες</th>
                        </tr>
                    </thead>
                    <tbody>
                        {paged.map((row) => (
                            <tr key={row.id} className="border-t border-ts-border">
                                <td className="px-3 py-2">{row.protocol_number}</td>
                                <td className="px-3 py-2">{row.direction_label}</td>
                                <td className="px-3 py-2">{row.sport || '—'}</td>
                                <td className="px-3 py-2">{row.document_date || '—'}</td>
                                <td className="px-3 py-2">{row.subject}</td>
                                <td className="px-3 py-2">{row.party || '—'}</td>
                                <td className="px-3 py-2">
                                    {row.file_url ? (
                                        <a href={row.file_url} className="text-ts-accent" target="_blank" rel="noreferrer">
                                            Αρχείο
                                        </a>
                                    ) : (
                                        '—'
                                    )}
                                </td>
                                <td className="px-3 py-2">{row.status_label}</td>
                                <td className="px-3 py-2 text-right">
                                    <button type="button" className="mr-2 text-ts-accent" onClick={() => openEdit(row)}>
                                        Επεξεργασία
                                    </button>
                                    <button
                                        type="button"
                                        className="text-rose-600"
                                        onClick={() => {
                                            if (confirm('Διαγραφή εγγραφής;')) router.delete(route(routes.destroy, row.id));
                                        }}
                                    >
                                        Διαγραφή
                                    </button>
                                </td>
                            </tr>
                        ))}
                        {!paged.length && (
                            <tr>
                                <td colSpan={9} className="px-3 py-8 text-center text-ts-muted">
                                    Δεν υπάρχουν δεδομένα στον πίνακα
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>

            <div className="mt-3 flex items-center justify-between text-sm text-ts-muted">
                <span>
                    Σελίδα {page} / {pages}
                </span>
                <div className="flex gap-2">
                    <button type="button" className={btnSecondary} disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
                        ‹
                    </button>
                    <button type="button" className={btnSecondary} disabled={page >= pages} onClick={() => setPage((p) => p + 1)}>
                        ›
                    </button>
                </div>
            </div>

            <Modal show={formOpen} onClose={() => setFormOpen(false)} maxWidth="lg">
                <form
                    className="grid gap-3 p-4 sm:grid-cols-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        const options = { forceFormData: true, onSuccess: () => setFormOpen(false) };
                        if (editing) {
                            form.transform((data) => ({ ...data, _method: 'patch' }));
                            form.post(route(routes.update, editing.id), {
                                ...options,
                                onFinish: () => form.transform((data) => data),
                            });
                        } else {
                            form.post(route(routes.store), options);
                        }
                    }}
                >
                    <h3 className="sm:col-span-2 text-base font-semibold">{editing ? 'Επεξεργασία εγγράφου' : 'Καταχώρηση Εγγράφου'}</h3>
                    <label className="text-xs text-ts-muted">
                        Αρ. Πρωτοκόλλου
                        <input type="number" required className={`mt-1 ${field}`} value={form.data.protocol_number} onChange={(e) => form.setData('protocol_number', e.target.value)} />
                    </label>
                    <label className="text-xs text-ts-muted">
                        Κατεύθυνση
                        <select className={`mt-1 ${field}`} value={form.data.direction} onChange={(e) => form.setData('direction', e.target.value)}>
                            <option value="in">Εισερχόμενο</option>
                            <option value="out">Εξερχόμενο</option>
                        </select>
                    </label>
                    <label className="text-xs text-ts-muted">
                        Άθλημα
                        <select className={`mt-1 ${field}`} value={form.data.sport} onChange={(e) => form.setData('sport', e.target.value)}>
                            <option value="">—</option>
                            {sports.map((s) => (
                                <option key={s} value={s}>
                                    {s}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-xs text-ts-muted">
                        Ημερομηνία
                        <input type="date" className={`mt-1 ${field}`} value={form.data.document_date} onChange={(e) => form.setData('document_date', e.target.value)} />
                    </label>
                    <label className="text-xs text-ts-muted sm:col-span-2">
                        Θέμα
                        <input required className={`mt-1 ${field}`} value={form.data.subject} onChange={(e) => form.setData('subject', e.target.value)} />
                    </label>
                    <label className="text-xs text-ts-muted sm:col-span-2">
                        Αποστολέας/Παραλήπτης
                        <input className={`mt-1 ${field}`} value={form.data.party} onChange={(e) => form.setData('party', e.target.value)} />
                    </label>
                    <label className="text-xs text-ts-muted">
                        Κατάσταση
                        <select className={`mt-1 ${field}`} value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                            <option value="recorded">Καταχωρημένο</option>
                            <option value="pending">Εκκρεμές</option>
                            <option value="archived">Αρχειοθετημένο</option>
                        </select>
                    </label>
                    <label className="text-xs text-ts-muted">
                        Αρχείο
                        <input type="file" className={`mt-1 ${field}`} onChange={(e) => form.setData('file', e.target.files?.[0] || null)} />
                    </label>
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
        </AdminLayout>
    );
}
