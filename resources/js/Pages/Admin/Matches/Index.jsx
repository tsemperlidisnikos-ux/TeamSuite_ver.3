import AdminLayout from '@/Layouts/AdminLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const field =
    'w-full rounded-md border border-ts-border bg-ts-surface px-2 py-1.5 text-sm text-ts-fg';
const btnPrimary =
    'rounded-md bg-ts-accent px-3 py-1.5 text-sm font-medium text-ts-accent-fg hover:bg-ts-accent-hover';
const btnSecondary =
    'rounded-md border border-ts-border bg-ts-surface px-3 py-1.5 text-sm text-ts-fg hover:bg-ts-hover';

const emptyForm = () => ({
    date: new Date().toISOString().slice(0, 10),
    time: '18:00',
    opponent: '',
    sport: '',
    academy_class_id: '',
    home_away: 'home',
    venue: '',
    status: 'scheduled',
    score_for: '',
    score_against: '',
    notes: '',
});

export default function Index({
    title = 'Αγώνες',
    subtitle,
    items,
    routes,
    classes = [],
    facilities = [],
    sports = [],
    filters = {},
    canManage = true,
}) {
    const flash = usePage().props.flash;
    const isCoach = usePage().props.auth?.user?.role === 'coach';
    const coachSport = isCoach ? sports[0] || '' : '';
    const rows = items?.data ?? [];
    const [editingId, setEditingId] = useState(null);
    const [q, setQ] = useState(filters.q || '');
    const [statusFilter, setStatusFilter] = useState(filters.status || '');
    const form = useForm(emptyForm());

    const classOptions = useMemo(() => {
        if (!form.data.sport) return classes;
        return classes.filter((c) => !c.sport || c.sport === form.data.sport);
    }, [classes, form.data.sport]);

    const startEdit = (row) => {
        const starts = row.starts_at ? new Date(row.starts_at) : null;
        setEditingId(row.id);
        form.setData({
            date: starts && !Number.isNaN(starts.getTime()) ? starts.toISOString().slice(0, 10) : String(row.starts_at || '').slice(0, 10),
            time: starts && !Number.isNaN(starts.getTime()) ? starts.toTimeString().slice(0, 5) : '18:00',
            opponent: row.opponent || '',
            sport: row.sport || row.meta?.sport || '',
            academy_class_id: row.academy_class_id || '',
            home_away: row.home_away || 'home',
            venue: row.venue && row.venue !== '—' ? row.venue : '',
            status: row.status || 'scheduled',
            score_for: row.score_for ?? '',
            score_against: row.score_against ?? '',
            notes: row.notes || row.meta?.notes || '',
        });
    };

    const resetForm = () => {
        setEditingId(null);
        form.setData(emptyForm());
    };

    return (
        <AdminLayout title={title}>
            <Head title={title} />
            {flash?.success && (
                <div className="mb-4 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">
                    {flash.success}
                </div>
            )}

            <div className="mb-4">
                <h2 className="text-xl font-semibold text-ts-fg">{title}</h2>
                {canManage
                    ? subtitle && <p className="text-sm text-ts-muted">{subtitle}</p>
                    : <p className="text-sm text-ts-muted">Αγώνες των τμημάτων του παιδιού σου.</p>}
            </div>

            {canManage && (
            <form
                className="mb-6 grid gap-3 rounded-lg border border-ts-border bg-ts-surface p-4 sm:grid-cols-2 lg:grid-cols-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (isCoach && coachSport && form.data.sport !== coachSport) {
                        form.setData('sport', coachSport);
                    }
                    if (editingId) {
                        form.patch(route(routes.update, editingId), { onSuccess: resetForm });
                    } else {
                        form.post(route(routes.store), { onSuccess: resetForm });
                    }
                }}
            >
                <h3 className="sm:col-span-2 lg:col-span-3 text-base font-semibold">{editingId ? 'Επεξεργασία αγώνα' : 'Νέος αγώνας'}</h3>
                <label className="text-xs text-ts-muted">
                    Ημερομηνία
                    <input type="date" required className={`mt-1 ${field}`} value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} />
                </label>
                <label className="text-xs text-ts-muted">
                    Ώρα
                    <input type="time" className={`mt-1 ${field}`} value={form.data.time} onChange={(e) => form.setData('time', e.target.value)} />
                </label>
                <label className="text-xs text-ts-muted">
                    Αντίπαλος
                    <input required className={`mt-1 ${field}`} value={form.data.opponent} onChange={(e) => form.setData('opponent', e.target.value)} />
                </label>
                <label className="text-xs text-ts-muted">
                    Άθλημα
                    <select
                        className={`mt-1 ${field}`}
                        value={isCoach ? coachSport : form.data.sport}
                        disabled={isCoach}
                        onChange={(e) => form.setData('sport', e.target.value)}
                    >
                        {!isCoach && <option value="">—</option>}
                        {sports.map((s) => (
                            <option key={s} value={s}>
                                {s}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="text-xs text-ts-muted">
                    Τμήμα
                    <select className={`mt-1 ${field}`} value={form.data.academy_class_id} onChange={(e) => form.setData('academy_class_id', e.target.value)}>
                        <option value="">—</option>
                        {classOptions.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.name}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="text-xs text-ts-muted">
                    Έδρα
                    <select className={`mt-1 ${field}`} value={form.data.home_away} onChange={(e) => form.setData('home_away', e.target.value)}>
                        <option value="home">Εντός</option>
                        <option value="away">Εκτός</option>
                        <option value="neutral">Ουδέτερο</option>
                    </select>
                </label>
                <label className="text-xs text-ts-muted">
                    Γήπεδο / Χώρος
                    <select className={`mt-1 ${field}`} value={form.data.venue} onChange={(e) => form.setData('venue', e.target.value)}>
                        <option value="">—</option>
                        {facilities.map((f) => (
                            <option key={f.id} value={f.name}>
                                {f.name}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="text-xs text-ts-muted">
                    Κατάσταση
                    <select className={`mt-1 ${field}`} value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                        <option value="scheduled">Προγραμματισμένος</option>
                        <option value="played">Ολοκληρώθηκε</option>
                        <option value="cancelled">Ακυρώθηκε</option>
                        <option value="postponed">Αναβληθείς</option>
                    </select>
                </label>
                {form.data.status === 'played' && (
                    <>
                        <label className="text-xs text-ts-muted">
                            Σκορ μας
                            <input type="number" min="0" className={`mt-1 ${field}`} value={form.data.score_for} onChange={(e) => form.setData('score_for', e.target.value)} />
                        </label>
                        <label className="text-xs text-ts-muted">
                            Σκορ αντιπάλου
                            <input type="number" min="0" className={`mt-1 ${field}`} value={form.data.score_against} onChange={(e) => form.setData('score_against', e.target.value)} />
                        </label>
                    </>
                )}
                <label className="text-xs text-ts-muted sm:col-span-2 lg:col-span-3">
                    Σημειώσεις / φύλλο αγώνα
                    <textarea className={`mt-1 ${field}`} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                </label>
                <div className="sm:col-span-2 lg:col-span-3 flex gap-2">
                    <button type="submit" className={btnPrimary}>
                        {editingId ? 'Αποθήκευση' : 'Καταχώρηση'}
                    </button>
                    {editingId && (
                        <button type="button" className={btnSecondary} onClick={resetForm}>
                            Άκυρο
                        </button>
                    )}
                </div>
            </form>
            )}

            <div className="mb-3 flex flex-wrap gap-2">
                <input className={`${field} max-w-xs`} placeholder="Αναζήτηση" value={q} onChange={(e) => setQ(e.target.value)} />
                <select className={`${field} max-w-[12rem]`} value={statusFilter} onChange={(e) => setStatusFilter(e.target.value)}>
                    <option value="">Κατάσταση</option>
                    <option value="scheduled">Προγραμματισμένος</option>
                    <option value="played">Ολοκληρώθηκε</option>
                    <option value="cancelled">Ακυρωμένος</option>
                    <option value="postponed">Αναβληθείς</option>
                </select>
                <button
                    type="button"
                    className={btnSecondary}
                    onClick={() => router.get(route('admin.matches.index'), { q, status: statusFilter }, { preserveState: true, replace: true })}
                >
                    Εφαρμογή
                </button>
            </div>

            <div className="overflow-x-auto rounded-lg border border-ts-border">
                <table className="min-w-full text-sm">
                    <thead className="bg-ts-surface-2 text-xs uppercase text-ts-muted">
                        <tr>
                            <th className="px-3 py-2 text-left">Ημερομηνία</th>
                            <th className="px-3 py-2 text-left">Τμήμα</th>
                            <th className="px-3 py-2 text-left">Αντίπαλος</th>
                            <th className="px-3 py-2 text-left">Έδρα</th>
                            <th className="px-3 py-2 text-left">Κατάσταση</th>
                            <th className="px-3 py-2 text-left">Γήπεδο / Χώρος</th>
                            {canManage && <th className="px-3 py-2 text-right">Ενέργειες</th>}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr
                                key={row.id}
                                className={`border-t border-ts-border ${canManage ? 'cursor-pointer' : ''}`}
                                onClick={() => canManage && startEdit(row)}
                            >
                                <td className="px-3 py-2">{row.date_label}</td>
                                <td className="px-3 py-2">{row.class_name}</td>
                                <td className="whitespace-pre-line px-3 py-2">{row.opponent_label || row.opponent}</td>
                                <td className="px-3 py-2">{row.home_away_label}</td>
                                <td className="px-3 py-2">{row.status_label}</td>
                                <td className="px-3 py-2">{row.venue}</td>
                                {canManage && (
                                <td className="px-3 py-2 text-right">
                                    <button
                                        type="button"
                                        className="text-rose-600"
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            if (confirm('Διαγραφή αγώνα;')) router.delete(route(routes.destroy, row.id));
                                        }}
                                    >
                                        Διαγραφή
                                    </button>
                                </td>
                                )}
                            </tr>
                        ))}
                        {!rows.length && (
                            <tr>
                                <td colSpan={canManage ? 7 : 6} className="px-3 py-8 text-center text-ts-muted">
                                    {canManage ? 'Δεν υπάρχουν αγώνες ακόμη.' : 'Δεν υπάρχουν αγώνες για το παιδί σου.'}
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </AdminLayout>
    );
}
