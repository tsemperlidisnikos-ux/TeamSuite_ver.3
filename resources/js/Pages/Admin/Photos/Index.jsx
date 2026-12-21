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

function albumLabel(photo) {
    const named = String(photo.album || '').trim();
    if (named) return named;
    return 'Χωρίς συλλογή';
}

export default function Index({
    title = 'Φωτογραφίες',
    subtitle,
    photos = [],
    consentAthletes = [],
    routes,
    canManage = true,
}) {
    const flash = usePage().props.flash;
    const [albumFilter, setAlbumFilter] = useState('');
    const [query, setQuery] = useState('');
    const [sortMode, setSortMode] = useState('newest');
    const [viewMode, setViewMode] = useState('grid');
    const [page, setPage] = useState(1);
    const [menuOpenId, setMenuOpenId] = useState(null);
    const [uploadOpen, setUploadOpen] = useState(false);
    const form = useForm({
        file: null,
        title: '',
        album: '',
        athlete_ids: [],
        gdpr_cleared: false,
    });

    const albums = useMemo(() => {
        const set = new Set(photos.map(albumLabel));
        return [...set].sort((a, b) => a.localeCompare(b, 'el'));
    }, [photos]);

    const filtered = useMemo(() => {
        const q = query.trim().toLowerCase();
        let rows = photos.filter((p) => {
            if (albumFilter && albumLabel(p) !== albumFilter) return false;
            if (q && !`${p.title || ''} ${p.album || ''}`.toLowerCase().includes(q)) return false;
            return true;
        });
        rows = [...rows].sort((a, b) => {
            if (sortMode === 'name') return String(a.title || '').localeCompare(String(b.title || ''), 'el');
            const da = a.created_at || '';
            const db = b.created_at || '';
            return sortMode === 'oldest' ? da.localeCompare(db) : db.localeCompare(da);
        });
        return rows;
    }, [photos, albumFilter, query, sortMode]);

    const pageSize = 12;
    const paged = filtered.slice((page - 1) * pageSize, page * pageSize);
    const pages = Math.max(1, Math.ceil(filtered.length / pageSize));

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
                {canManage && (
                    <button type="button" className={btnPrimary} onClick={() => setUploadOpen(true)}>
                        ΑΝΕΒΑΣΜΑ ΦΩΤΟΓΡΑΦΙΩΝ
                    </button>
                )}
            </div>

            <div className="mb-4 flex flex-wrap gap-2">
                <select className={`${field} max-w-[14rem]`} value={albumFilter} onChange={(e) => setAlbumFilter(e.target.value)}>
                    <option value="">Όλες οι συλλογές</option>
                    {albums.map((album) => (
                        <option key={album} value={album}>
                            {album}
                        </option>
                    ))}
                </select>
                <input
                    className={`${field} max-w-xs`}
                    placeholder="Αναζήτηση φωτογραφιών"
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                />
                <select className={`${field} max-w-[12rem]`} value={sortMode} onChange={(e) => setSortMode(e.target.value)}>
                    <option value="newest">Νεότερες</option>
                    <option value="oldest">Παλαιότερες</option>
                    <option value="name">Όνομα</option>
                </select>
                <button type="button" className={viewMode === 'grid' ? btnPrimary : btnSecondary} onClick={() => setViewMode('grid')}>
                    Πλέγμα
                </button>
                <button type="button" className={viewMode === 'list' ? btnPrimary : btnSecondary} onClick={() => setViewMode('list')}>
                    Λίστα
                </button>
            </div>

            {viewMode === 'grid' ? (
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {paged.map((photo) => (
                        <article key={photo.id} className="relative overflow-hidden rounded-lg border border-ts-border bg-ts-surface">
                            <img src={photo.url || photo.path} alt={photo.title} className="h-40 w-full object-cover" />
                            <div className="p-3">
                                <div className="font-medium text-ts-fg">{photo.title}</div>
                                <div className="text-xs text-ts-muted">{albumLabel(photo)}</div>
                            </div>
                            {canManage && (
                            <button
                                type="button"
                                className="absolute right-2 top-2 rounded bg-black/50 px-2 py-1 text-xs text-white"
                                onClick={() => setMenuOpenId(menuOpenId === photo.id ? null : photo.id)}
                            >
                                ⋯
                            </button>
                            )}
                            {canManage && menuOpenId === photo.id && (
                                <div className="absolute right-2 top-9 rounded border border-ts-border bg-ts-surface p-2 text-sm">
                                    <button
                                        type="button"
                                        className="text-rose-600"
                                        onClick={() => {
                                            if (confirm('Διαγραφή φωτογραφίας;')) {
                                                router.delete(route(routes.destroy, photo.id));
                                            }
                                        }}
                                    >
                                        Διαγραφή
                                    </button>
                                </div>
                            )}
                        </article>
                    ))}
                </div>
            ) : (
                <div className="overflow-x-auto rounded-lg border border-ts-border">
                    <table className="min-w-full text-sm">
                        <thead className="bg-ts-surface-2 text-xs uppercase text-ts-muted">
                            <tr>
                                <th className="px-3 py-2 text-left">Τίτλος</th>
                                <th className="px-3 py-2 text-left">Συλλογή</th>
                                {canManage && <th className="px-3 py-2 text-right">Ενέργειες</th>}
                            </tr>
                        </thead>
                        <tbody>
                            {paged.map((photo) => (
                                <tr key={photo.id} className="border-t border-ts-border">
                                    <td className="px-3 py-2">{photo.title}</td>
                                    <td className="px-3 py-2">{albumLabel(photo)}</td>
                                    {canManage && (
                                    <td className="px-3 py-2 text-right">
                                        <button
                                            type="button"
                                            className="text-rose-600"
                                            onClick={() => {
                                                if (confirm('Διαγραφή φωτογραφίας;')) {
                                                    router.delete(route(routes.destroy, photo.id));
                                                }
                                            }}
                                        >
                                            Διαγραφή
                                        </button>
                                    </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {!paged.length && <p className="py-8 text-center text-sm text-ts-muted">Δεν υπάρχουν φωτογραφίες ακόμη.</p>}

            <div className="mt-4 flex items-center justify-between text-sm text-ts-muted">
                <span>
                    Σελίδα {page} / {pages}
                </span>
                <div className="flex gap-2">
                    <button type="button" className={btnSecondary} disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
                        Προηγούμενη
                    </button>
                    <button type="button" className={btnSecondary} disabled={page >= pages} onClick={() => setPage((p) => p + 1)}>
                        Επόμενη
                    </button>
                </div>
            </div>

            <Modal show={uploadOpen} onClose={() => setUploadOpen(false)} maxWidth="lg">
                <form
                    className="space-y-3 p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(route(routes.store), {
                            forceFormData: true,
                            onSuccess: () => {
                                setUploadOpen(false);
                                form.reset();
                            },
                        });
                    }}
                >
                    <h3 className="text-base font-semibold">ΑΝΕΒΑΣΜΑ ΦΩΤΟΓΡΑΦΙΩΝ</h3>
                    <label className="block text-xs text-ts-muted">
                        Αρχείο
                        <input
                            type="file"
                            accept="image/*"
                            required
                            className={`mt-1 ${field}`}
                            onChange={(e) => form.setData('file', e.target.files?.[0] || null)}
                        />
                    </label>
                    <label className="block text-xs text-ts-muted">
                        Τίτλος / λεζάντα
                        <input className={`mt-1 ${field}`} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                    </label>
                    <label className="block text-xs text-ts-muted">
                        Συλλογή
                        <input className={`mt-1 ${field}`} value={form.data.album} onChange={(e) => form.setData('album', e.target.value)} />
                    </label>
                    <div>
                        <div className="mb-1 text-xs text-ts-muted">Αθλητές με συγκατάθεση φωτογραφίας / gallery</div>
                        <div className="max-h-40 space-y-1 overflow-y-auto rounded border border-ts-border p-2">
                            {consentAthletes.map((a) => (
                                <label key={a.id} className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={form.data.athlete_ids.includes(a.id)}
                                        onChange={() => {
                                            const next = form.data.athlete_ids.includes(a.id)
                                                ? form.data.athlete_ids.filter((id) => id !== a.id)
                                                : [...form.data.athlete_ids, a.id];
                                            form.setData('athlete_ids', next);
                                        }}
                                    />
                                    {a.name}
                                </label>
                            ))}
                            {!consentAthletes.length && <p className="text-xs text-ts-muted">Δεν υπάρχουν αθλητές με συγκατάθεση.</p>}
                        </div>
                    </div>
                    <div className="flex justify-end gap-2">
                        <button type="button" className={btnSecondary} onClick={() => setUploadOpen(false)}>
                            Άκυρο
                        </button>
                        <button type="submit" className={btnPrimary} disabled={form.processing}>
                            Ανέβασμα
                        </button>
                    </div>
                </form>
            </Modal>
        </AdminLayout>
    );
}
