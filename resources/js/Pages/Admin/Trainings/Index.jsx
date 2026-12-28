import CourtConflictBanner from '@/Components/CourtConflictBanner';
import Modal from '@/Components/Modal';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const WEEKDAYS = [
    { value: 1, label: 'Δευτέρα' },
    { value: 2, label: 'Τρίτη' },
    { value: 3, label: 'Τετάρτη' },
    { value: 4, label: 'Πέμπτη' },
    { value: 5, label: 'Παρασκευή' },
    { value: 6, label: 'Σάββατο' },
    { value: 0, label: 'Κυριακή' },
];

const field =
    'w-full rounded-md border border-ts-border bg-ts-surface px-2 py-1.5 text-sm text-ts-fg';
const btnPrimary =
    'rounded-md bg-ts-accent px-3 py-1.5 text-sm font-medium text-ts-accent-fg hover:bg-ts-accent-hover';
const btnSecondary =
    'rounded-md border border-ts-border bg-ts-surface px-3 py-1.5 text-sm text-ts-fg hover:bg-ts-hover';

const emptyForm = {
    date: '',
    start_time: '18:00',
    end_time: '19:30',
    location: '',
    facility_id: '',
    sport: '',
    academy_class_id: '',
    attendance_required: true,
    notes: '',
    status: 'scheduled',
};

export default function Index({
    title = 'Προπονήσεις',
    subtitle,
    items,
    routes,
    classes = [],
    sports = [],
    facilities = [],
    missingAttendance = [],
    missingAttendanceCount = 0,
    filters = {},
    canManage = true,
    courtConflicts = [],
}) {
    const { flash, errors } = usePage().props;
    const rows = items?.data ?? [];
    const [selected, setSelected] = useState([]);
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [recurringOpen, setRecurringOpen] = useState(false);
    const [bulkOpen, setBulkOpen] = useState(false);
    const [q, setQ] = useState(filters.q || '');
    const [status, setStatus] = useState(filters.status || '');

    const form = useForm({ ...emptyForm });
    const recurring = useForm({
        sport: '',
        academy_class_id: '',
        attendance_required: true,
        weekdays: [1],
        start_date: '',
        end_date: '',
        starts_time: '18:00',
        ends_time: '19:30',
        weekday_times: {},
        location: '',
        facility_id: '',
        notes: '',
    });
    const bulk = useForm({
        ids: [],
        start_time: '',
        end_time: '',
        location: '',
        facility_id: '',
        status: '',
    });

    const classOptions = useMemo(() => {
        if (!form.data.sport && !recurring.data.sport) return classes;
        const sport = formOpen ? form.data.sport : recurring.data.sport;
        if (!sport) return classes;
        return classes.filter((c) => (c.sport || '') === sport);
    }, [classes, form.data.sport, recurring.data.sport, formOpen]);

    const openCreate = () => {
        setEditing(null);
        form.setData({ ...emptyForm });
        setFormOpen(true);
    };

    const openEdit = (row) => {
        setEditing(row);
        form.setData({
            date: row.date || String(row.starts_at || '').slice(0, 10),
            start_time: row.start_time && row.start_time !== '—' ? row.start_time : '18:00',
            end_time: row.end_time && row.end_time !== '—' ? row.end_time : '19:30',
            location: row.location && row.location !== '—' ? row.location : row.title || '',
            facility_id: row.facility_id || '',
            sport: row.sport && row.sport !== '—' ? row.sport : '',
            academy_class_id: row.academy_class_id || '',
            attendance_required: row.attendance_required !== false,
            notes: row.notes && row.notes !== '—' ? row.notes : '',
            status: row.status || 'scheduled',
        });
        setFormOpen(true);
    };

    const submit = (e) => {
        e.preventDefault();
        const facility = facilities.find((f) => f.id === form.data.facility_id);
        form.transform((data) => ({
            ...data,
            location: data.location || facility?.name || 'Προπόνηση',
            title: data.location || facility?.name || 'Προπόνηση',
            attendance_required: data.attendance_required ? 1 : 0,
        }));
        const options = {
            preserveScroll: true,
            onSuccess: () => setFormOpen(false),
            onFinish: () => form.transform((data) => data),
        };
        if (editing) {
            form.patch(route(routes.update, editing.id), options);
        } else {
            form.post(route(routes.store), options);
        }
    };

    const toggle = (id) => {
        setSelected((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
    };

    const applyFilters = () => {
        router.get(route('admin.trainings.index'), { q, status }, { preserveState: true, replace: true });
    };

    return (
        <AdminLayout title={title}>
            <Head title={title} />
            {flash?.success && (
                <div className="mb-4 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">
                    {flash.success}
                </div>
            )}
            {errors && Object.keys(errors).length > 0 ? (
                <div className="mb-4 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800">
                    {Object.values(errors).flat().join(' ')}
                </div>
            ) : null}
            {canManage ? (
                <CourtConflictBanner
                    conflicts={courtConflicts}
                    href={route('admin.calendar.index')}
                />
            ) : null}

            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="text-xl font-semibold text-ts-fg">{title}</h2>
                    {canManage
                        ? subtitle && <p className="text-sm text-ts-muted">{subtitle}</p>
                        : <p className="text-sm text-ts-muted">Προπονήσεις των τμημάτων του παιδιού σου.</p>}
                </div>
                {canManage && (
                <div className="flex flex-wrap gap-2">
                    <button type="button" className={btnSecondary} onClick={() => setRecurringOpen(true)}>
                        Επαναλαμβανόμενες προπονήσεις
                    </button>
                    <button
                        type="button"
                        className={btnSecondary}
                        onClick={() => router.post(route('admin.trainings.remind-tomorrow'))}
                    >
                        Υπενθύμιση αύριο
                    </button>
                    <button
                        type="button"
                        className={btnSecondary}
                        disabled={!selected.length}
                        onClick={() => {
                            bulk.setData({ ...bulk.data, ids: selected });
                            setBulkOpen(true);
                        }}
                    >
                        Μαζική επεξεργασία
                    </button>
                    <button
                        type="button"
                        className={btnSecondary}
                        disabled={!selected.length}
                        onClick={() => {
                            if (confirm('Μαζική διαγραφή των επιλεγμένων προπονήσεων; Θέλεις να ειδοποιηθούν οι αθλητές;')) {
                                router.post(route('admin.trainings.bulk-delete'), { ids: selected });
                            }
                        }}
                    >
                        Μαζική διαγραφή
                    </button>
                    <button type="button" className={btnPrimary} onClick={openCreate}>
                        + Νέα προπόνηση
                    </button>
                </div>
                )}
            </div>

            {missingAttendanceCount > 0 && (
                <div className="mb-4 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                    Λείπει παρουσιολόγιο από {missingAttendanceCount} προπονήσεις.
                    <ul className="mt-1 list-disc pl-5">
                        {missingAttendance.slice(0, 5).map((row) => (
                            <li key={row.id || row.training_id}>{row.label || row.title || row.date}</li>
                        ))}
                    </ul>
                </div>
            )}

            <div className="mb-3 flex flex-wrap gap-2">
                <input
                    className={`${field} max-w-xs`}
                    placeholder="Αναζήτηση"
                    value={q}
                    onChange={(e) => setQ(e.target.value)}
                />
                <select className={`${field} max-w-[12rem]`} value={status} onChange={(e) => setStatus(e.target.value)}>
                    <option value="">Κατάσταση</option>
                    <option value="scheduled">Προγραμματισμένη</option>
                    <option value="done">Ολοκληρωμένη</option>
                    <option value="cancelled">Ακυρωμένη</option>
                </select>
                <button type="button" className={btnSecondary} onClick={applyFilters}>
                    Εφαρμογή
                </button>
            </div>

            <div className="overflow-x-auto rounded-lg border border-ts-border">
                <table className="min-w-full text-sm">
                    <thead className="bg-ts-surface-2 text-xs uppercase text-ts-muted">
                        <tr>
                            {canManage && <th className="px-3 py-2" />}
                            <th className="px-3 py-2 text-left">Ημερομηνία</th>
                            <th className="px-3 py-2 text-left">Έναρξη</th>
                            <th className="px-3 py-2 text-left">Λήξη</th>
                            <th className="px-3 py-2 text-left">Τοποθεσία</th>
                            <th className="px-3 py-2 text-left">Άθλημα</th>
                            <th className="px-3 py-2 text-left">Τμήμα</th>
                            <th className="px-3 py-2 text-left">Σημειώσεις</th>
                            {canManage && <th className="px-3 py-2 text-right">Ενέργειες</th>}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr key={row.id} className="border-t border-ts-border">
                                {canManage && (
                                <td className="px-3 py-2">
                                    <input type="checkbox" checked={selected.includes(row.id)} onChange={() => toggle(row.id)} />
                                </td>
                                )}
                                <td className="px-3 py-2">{row.date_label || row.date || '—'}</td>
                                <td className="px-3 py-2">{row.start_time}</td>
                                <td className="px-3 py-2">{row.end_time}</td>
                                <td className="px-3 py-2">{row.location}</td>
                                <td className="px-3 py-2">{row.sport}</td>
                                <td className="px-3 py-2">{row.class_name}</td>
                                <td className="px-3 py-2">{row.notes}</td>
                                {canManage && (
                                <td className="px-3 py-2 text-right">
                                    <button type="button" className="mr-2 text-ts-accent" onClick={() => openEdit(row)}>
                                        Επεξεργασία
                                    </button>
                                    <button
                                        type="button"
                                        className="text-rose-600"
                                        onClick={() => {
                                            if (confirm('Διαγραφή προπόνησης; Θέλεις να ειδοποιηθούν οι αθλητές;')) {
                                                router.delete(route(routes.destroy, row.id));
                                            }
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
                                <td colSpan={canManage ? 9 : 7} className="px-3 py-8 text-center text-ts-muted">
                                    {canManage
                                        ? 'Πάτα «+ Νέα προπόνηση» για να προσθέσεις την πρώτη.'
                                        : 'Δεν υπάρχουν προπονήσεις για προβολή.'}
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>

            <Modal show={formOpen} onClose={() => setFormOpen(false)} maxWidth="lg">
                <form className="grid gap-3 p-4 sm:grid-cols-2" onSubmit={submit}>
                    <h3 className="sm:col-span-2 text-base font-semibold">{editing ? 'Επεξεργασία προπόνησης' : 'Νέα προπόνηση'}</h3>
                    <label className="text-xs text-ts-muted">
                        Ημερομηνία
                        <input type="date" required className={`mt-1 ${field}`} value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} />
                    </label>
                    <label className="text-xs text-ts-muted">
                        Ώρα έναρξης
                        <input type="time" className={`mt-1 ${field}`} value={form.data.start_time} onChange={(e) => form.setData('start_time', e.target.value)} />
                    </label>
                    <label className="text-xs text-ts-muted">
                        Ώρα λήξης
                        <input type="time" className={`mt-1 ${field}`} value={form.data.end_time} onChange={(e) => form.setData('end_time', e.target.value)} />
                    </label>
                    <label className="text-xs text-ts-muted">
                        Τοποθεσία / Γήπεδο
                        <select
                            className={`mt-1 ${field}`}
                            value={form.data.facility_id}
                            onChange={(e) => {
                                const facility = facilities.find((f) => f.id === e.target.value);
                                form.setData({
                                    ...form.data,
                                    facility_id: e.target.value,
                                    location: facility?.name || form.data.location,
                                });
                            }}
                        >
                            <option value="">—</option>
                            {facilities.map((f) => (
                                <option key={f.id} value={f.id}>
                                    {f.name}
                                </option>
                            ))}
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
                        Τμήμα
                        <select
                            className={`mt-1 ${field}`}
                            value={form.data.academy_class_id}
                            onChange={(e) => form.setData('academy_class_id', e.target.value)}
                        >
                            <option value="">—</option>
                            {classOptions.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-xs text-ts-muted">
                        Παρουσιολόγιο
                        <select
                            className={`mt-1 ${field}`}
                            value={form.data.attendance_required ? '1' : '0'}
                            onChange={(e) => form.setData('attendance_required', e.target.value === '1')}
                        >
                            <option value="1">Απαιτείται</option>
                            <option value="0">Δεν απαιτείται</option>
                        </select>
                    </label>
                    <label className="text-xs text-ts-muted sm:col-span-2">
                        Σημειώσεις
                        <textarea className={`mt-1 ${field}`} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                    </label>
                    {form.errors.facility_id ? (
                        <p className="sm:col-span-2 text-sm text-rose-700">{form.errors.facility_id}</p>
                    ) : null}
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

            <Modal show={recurringOpen} onClose={() => setRecurringOpen(false)} maxWidth="2xl">
                <form
                    className="grid gap-3 p-4 sm:grid-cols-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        recurring.post(route('admin.trainings.recurring'), {
                            onSuccess: () => setRecurringOpen(false),
                        });
                    }}
                >
                    <h3 className="sm:col-span-2 text-base font-semibold">Επαναλαμβανόμενες προπονήσεις</h3>
                    <label className="text-xs text-ts-muted">
                        Άθλημα
                        <select className={`mt-1 ${field}`} value={recurring.data.sport} onChange={(e) => recurring.setData('sport', e.target.value)}>
                            <option value="">—</option>
                            {sports.map((s) => (
                                <option key={s} value={s}>
                                    {s}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-xs text-ts-muted">
                        Τμήμα
                        <select
                            className={`mt-1 ${field}`}
                            value={recurring.data.academy_class_id}
                            onChange={(e) => recurring.setData('academy_class_id', e.target.value)}
                        >
                            <option value="">—</option>
                            {classes.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-xs text-ts-muted">
                        Παρουσιολόγιο
                        <select
                            className={`mt-1 ${field}`}
                            value={recurring.data.attendance_required ? '1' : '0'}
                            onChange={(e) => recurring.setData('attendance_required', e.target.value === '1')}
                        >
                            <option value="1">Απαιτείται</option>
                            <option value="0">Δεν απαιτείται</option>
                        </select>
                    </label>
                    <div className="sm:col-span-2">
                        <div className="mb-1 text-xs text-ts-muted">Ημέρες εβδομάδας</div>
                        <div className="flex flex-wrap gap-2">
                            {WEEKDAYS.map((d) => (
                                <label key={d.value} className="flex items-center gap-1 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={recurring.data.weekdays.includes(d.value)}
                                        onChange={() => {
                                            const next = recurring.data.weekdays.includes(d.value)
                                                ? recurring.data.weekdays.filter((x) => x !== d.value)
                                                : [...recurring.data.weekdays, d.value];
                                            recurring.setData('weekdays', next);
                                        }}
                                    />
                                    {d.label}
                                </label>
                            ))}
                        </div>
                    </div>
                    <label className="text-xs text-ts-muted">
                        Ημ. έναρξης
                        <input type="date" className={`mt-1 ${field}`} value={recurring.data.start_date} onChange={(e) => recurring.setData('start_date', e.target.value)} />
                    </label>
                    <label className="text-xs text-ts-muted">
                        Ημ. λήξης
                        <input type="date" className={`mt-1 ${field}`} value={recurring.data.end_date} onChange={(e) => recurring.setData('end_date', e.target.value)} />
                    </label>
                    <label className="text-xs text-ts-muted">
                        Ώρα έναρξης (προεπιλογή)
                        <input type="time" className={`mt-1 ${field}`} value={recurring.data.starts_time} onChange={(e) => recurring.setData('starts_time', e.target.value)} />
                    </label>
                    <label className="text-xs text-ts-muted">
                        Ώρα λήξης (προεπιλογή)
                        <input type="time" className={`mt-1 ${field}`} value={recurring.data.ends_time} onChange={(e) => recurring.setData('ends_time', e.target.value)} />
                    </label>
                    <div className="sm:col-span-2 space-y-2">
                        <div className="text-xs text-ts-muted">Ώρες ανά ημέρα</div>
                        {recurring.data.weekdays.map((dow) => {
                            const current = recurring.data.weekday_times[dow] || {};
                            return (
                                <div key={dow} className="grid grid-cols-4 gap-2">
                                    <span className="self-center text-sm">{WEEKDAYS.find((d) => d.value === dow)?.label}</span>
                                    <input
                                        type="time"
                                        className={field}
                                        value={current.start_time || recurring.data.starts_time}
                                        onChange={(e) =>
                                            recurring.setData('weekday_times', {
                                                ...recurring.data.weekday_times,
                                                [dow]: { ...current, start_time: e.target.value },
                                            })
                                        }
                                    />
                                    <input
                                        type="time"
                                        className={field}
                                        value={current.end_time || recurring.data.ends_time}
                                        onChange={(e) =>
                                            recurring.setData('weekday_times', {
                                                ...recurring.data.weekday_times,
                                                [dow]: { ...current, end_time: e.target.value },
                                            })
                                        }
                                    />
                                    <input
                                        className={field}
                                        placeholder="Τοποθεσία"
                                        value={current.location || ''}
                                        onChange={(e) =>
                                            recurring.setData('weekday_times', {
                                                ...recurring.data.weekday_times,
                                                [dow]: { ...current, location: e.target.value },
                                            })
                                        }
                                    />
                                </div>
                            );
                        })}
                    </div>
                    <label className="text-xs text-ts-muted">
                        Τοποθεσία / Γήπεδο
                        <select
                            className={`mt-1 ${field}`}
                            value={recurring.data.facility_id}
                            onChange={(e) => {
                                const facility = facilities.find((f) => f.id === e.target.value);
                                recurring.setData({
                                    ...recurring.data,
                                    facility_id: e.target.value,
                                    location: facility?.name || recurring.data.location,
                                });
                            }}
                        >
                            <option value="">—</option>
                            {facilities.map((f) => (
                                <option key={f.id} value={f.id}>
                                    {f.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-xs text-ts-muted sm:col-span-2">
                        Σημειώσεις
                        <textarea className={`mt-1 ${field}`} value={recurring.data.notes} onChange={(e) => recurring.setData('notes', e.target.value)} />
                    </label>
                    {recurring.errors.facility_id ? (
                        <p className="sm:col-span-2 text-sm text-rose-700">{recurring.errors.facility_id}</p>
                    ) : null}
                    <div className="sm:col-span-2 flex justify-end gap-2">
                        <button type="button" className={btnSecondary} onClick={() => setRecurringOpen(false)}>
                            Άκυρο
                        </button>
                        <button type="submit" className={btnPrimary}>
                            Αποθήκευση
                        </button>
                    </div>
                </form>
            </Modal>

            <Modal show={bulkOpen} onClose={() => setBulkOpen(false)}>
                <form
                    className="space-y-3 p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        bulk.post(route('admin.trainings.bulk'), { onSuccess: () => setBulkOpen(false) });
                    }}
                >
                    <h3 className="text-base font-semibold">Μαζική επεξεργασία</h3>
                    <label className="block text-xs text-ts-muted">
                        Ώρα έναρξης
                        <input type="time" className={`mt-1 ${field}`} value={bulk.data.start_time} onChange={(e) => bulk.setData('start_time', e.target.value)} />
                    </label>
                    <label className="block text-xs text-ts-muted">
                        Ώρα λήξης
                        <input type="time" className={`mt-1 ${field}`} value={bulk.data.end_time} onChange={(e) => bulk.setData('end_time', e.target.value)} />
                    </label>
                    <label className="block text-xs text-ts-muted">
                        Τοποθεσία / Γήπεδο
                        <select
                            className={`mt-1 ${field}`}
                            value={bulk.data.facility_id}
                            onChange={(e) => {
                                const facility = facilities.find((f) => f.id === e.target.value);
                                bulk.setData({
                                    ...bulk.data,
                                    facility_id: e.target.value,
                                    location: facility?.name || '',
                                });
                            }}
                        >
                            <option value="">—</option>
                            {facilities.map((f) => (
                                <option key={f.id} value={f.id}>
                                    {f.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    {bulk.errors.facility_id ? (
                        <p className="text-sm text-rose-700">{bulk.errors.facility_id}</p>
                    ) : null}
                    <div className="flex justify-end gap-2">
                        <button type="button" className={btnSecondary} onClick={() => setBulkOpen(false)}>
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
