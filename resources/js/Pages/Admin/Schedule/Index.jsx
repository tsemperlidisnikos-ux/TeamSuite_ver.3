import CourtConflictBanner from '@/Components/CourtConflictBanner';
import Modal from '@/Components/Modal';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const HOUR_START = 8;
const HOUR_END = 24;
const HOURS = Array.from({ length: HOUR_END - HOUR_START }, (_, i) => HOUR_START + i);
const PX_PER_HOUR = 56;
const WEEKDAY_ORDER = [1, 2, 3, 4, 5, 6, 0];
const DAY_NAMES = ['Κυριακή', 'Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο'];

const field =
    'w-full rounded-md border border-ts-border bg-ts-surface px-2 py-1.5 text-sm text-ts-fg';
const btnPrimary =
    'rounded-md bg-ts-accent px-3 py-1.5 text-sm font-medium text-ts-accent-fg hover:bg-ts-accent-hover';
const btnSecondary =
    'rounded-md border border-ts-border bg-ts-surface px-3 py-1.5 text-sm text-ts-fg hover:bg-ts-hover';

function pad(n) {
    return String(n).padStart(2, '0');
}

function parseTimeToMinutes(value) {
    const [h, m] = String(value || '00:00').split(':').map(Number);
    return (h || 0) * 60 + (m || 0);
}

function startOfWeekMonday(date) {
    const d = new Date(date);
    d.setHours(12, 0, 0, 0);
    const offset = (d.getDay() + 6) % 7;
    d.setDate(d.getDate() - offset);
    return d;
}

function addDays(date, days) {
    const d = new Date(date);
    d.setDate(d.getDate() + days);
    return d;
}

function toIso(date) {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

function formatDayHeader(date) {
    return `${DAY_NAMES[date.getDay()].toUpperCase()} ${pad(date.getDate())}/${pad(date.getMonth() + 1)}`;
}

function formatWeekRange(monday) {
    const sunday = addDays(monday, 6);
    return `${pad(monday.getDate())}/${pad(monday.getMonth() + 1)} – ${pad(sunday.getDate())}/${pad(sunday.getMonth() + 1)}/${sunday.getFullYear()}`;
}

export default function Index({
    title = 'Πρόγραμμα',
    classes = [],
    facilities = [],
    sports = [],
    slots = [],
    weekTrainings = [],
    weekMatches = [],
    weekStart,
    routes,
    familyReadOnly = false,
    courtConflicts = [],
}) {
    const { flash, errors } = usePage().props;
    const isCoach = usePage().props.auth?.user?.role === 'coach';
    const canEdit = !isCoach && !familyReadOnly;
    const [sportFilter, setSportFilter] = useState(() => (isCoach ? sports[0] || '' : ''));
    const [classFilter, setClassFilter] = useState(() => (isCoach ? classes[0]?.id || '' : ''));
    const [week, setWeek] = useState(() => startOfWeekMonday(weekStart ? new Date(`${weekStart}T12:00:00`) : new Date()));
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState(null);

    const form = useForm({
        academy_class_id: '',
        weekday: 1,
        starts_at: '17:00',
        ends_at: '18:30',
        facility_id: '',
        title: '',
    });

    const classesForSport = useMemo(() => {
        if (!sportFilter) return classes;
        return classes.filter((c) => (c.sport || '') === sportFilter);
    }, [classes, sportFilter]);

    const laneNames = useMemo(() => {
        const names = facilities.map((f) => f.name).filter(Boolean);
        return names.length ? names : ['Χωρίς χώρο'];
    }, [facilities]);

    const days = WEEKDAY_ORDER.map((dow, i) => {
        const date = addDays(week, i);
        return { dow, date, iso: toIso(date) };
    });

    const visibleSlots = slots.filter((slot) => {
        if (sportFilter && (slot.sport || '') !== sportFilter) return false;
        if (classFilter && slot.academy_class_id !== classFilter) return false;
        return true;
    });

    const openCreate = () => {
        setEditing(null);
        form.setData({
            academy_class_id: classFilter || '',
            weekday: 1,
            starts_at: '17:00',
            ends_at: '18:30',
            facility_id: facilities[0]?.id || '',
            title: '',
        });
        setOpen(true);
    };

    const openEdit = (slot) => {
        setEditing(slot);
        form.setData({
            academy_class_id: slot.academy_class_id || '',
            weekday: Number(slot.weekday ?? 1),
            starts_at: slot.starts_at || '17:00',
            ends_at: slot.ends_at || '18:30',
            facility_id: slot.facility_id || '',
            title: slot.title || '',
        });
        setOpen(true);
    };

    const submit = (e) => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        };
        if (editing) {
            form.patch(route(routes.update, editing.id), options);
        } else {
            form.post(route(routes.store), options);
        }
    };

    const shiftWeek = (delta) => {
        const next = addDays(week, delta * 7);
        setWeek(next);
        router.get(route('admin.schedule.index'), { week: toIso(next) }, { preserveState: true, replace: true });
    };

    const gridHeight = (HOUR_END - HOUR_START) * PX_PER_HOUR;

    const blocksFor = (day, lane) => {
        const dateIso = day.iso;
        const trainingBlocks = weekTrainings
            .filter((t) => t.date === dateIso)
            .filter((t) => !sportFilter || (t.sport || '') === sportFilter)
            .filter((t) => !classFilter || t.academy_class_id === classFilter)
            .filter((t) => (t.location || 'Χωρίς χώρο') === lane || (!t.location && lane === 'Χωρίς χώρο'))
            .map((t) => ({ ...t, kind: 'training' }));
        const matchBlocks = weekMatches
            .filter((m) => m.date === dateIso)
            .filter((m) => !sportFilter || (m.sport || '') === sportFilter)
            .filter((m) => !classFilter || m.academy_class_id === classFilter)
            .filter((m) => (m.location || 'Χωρίς χώρο') === lane || (!m.location && lane === 'Χωρίς χώρο'))
            .map((m) => ({ ...m, kind: 'match' }));
        const slotBlocks = visibleSlots
            .filter((s) => Number(s.weekday) === day.dow)
            .filter((s) => (s.location || 'Χωρίς χώρο') === lane || (!s.location && lane === 'Χωρίς χώρο'))
            .map((s) => ({ ...s, kind: 'slot', start_time: s.starts_at, end_time: s.ends_at }));
        return [...slotBlocks, ...trainingBlocks, ...matchBlocks];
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
            {!familyReadOnly ? (
                <CourtConflictBanner
                    conflicts={courtConflicts}
                    href={route('admin.calendar.index')}
                />
            ) : null}

            <div className="mb-4 flex flex-wrap items-end gap-3 rounded-lg border border-ts-border bg-ts-surface p-3">
                <label className="text-xs text-ts-muted">
                    Άθλημα
                    <select
                        className={`mt-1 ${field}`}
                        value={sportFilter}
                        disabled={isCoach}
                        onChange={(e) => {
                            setSportFilter(e.target.value);
                            setClassFilter('');
                        }}
                    >
                        {!isCoach && <option value="">Όλα τα αθλήματα</option>}
                        {sports.map((s) => (
                            <option key={s} value={s}>
                                {s}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="text-xs text-ts-muted">
                    Επιλογή Τμήματος
                    <select
                        className={`mt-1 ${field}`}
                        value={classFilter}
                        onChange={(e) => setClassFilter(e.target.value)}
                    >
                        {!isCoach && <option value="">Όλα τα τμήματα</option>}
                        {classesForSport.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.name}
                                {c.age_group ? ` · ${c.age_group}` : ''}
                            </option>
                        ))}
                    </select>
                </label>
                <div className="text-xs text-ts-muted">
                    Εβδομάδα
                    <div className="mt-1 flex items-center gap-2">
                        <button type="button" className={btnSecondary} onClick={() => shiftWeek(-1)} aria-label="Προηγούμενη εβδομάδα">
                            ‹
                        </button>
                        <strong className="text-sm text-ts-fg">{formatWeekRange(week)}</strong>
                        <button type="button" className={btnSecondary} onClick={() => shiftWeek(1)} aria-label="Επόμενη εβδομάδα">
                            ›
                        </button>
                    </div>
                </div>
                <div className="ml-auto flex flex-wrap gap-2">
                    <button
                        type="button"
                        className={btnSecondary}
                        onClick={() => {
                            const today = startOfWeekMonday(new Date());
                            setWeek(today);
                            router.get(route('admin.schedule.index'), { week: toIso(today) }, { preserveState: true, replace: true });
                        }}
                    >
                        Σήμερα
                    </button>
                    {canEdit && (
                        <button
                            type="button"
                            className={btnSecondary}
                            onClick={() => router.post(route('admin.schedule.generate-trainings'), { from: toIso(week), days: 7 })}
                        >
                            Προπονήσεις από πρόγραμμα
                        </button>
                    )}
                    {canEdit ? (
                    <button type="button" className={btnPrimary} onClick={openCreate}>
                        Νέα Ώρα
                    </button>
                    ) : null}
                </div>
            </div>

            <div className="mb-3 flex flex-wrap gap-4 text-sm">
                <span className="inline-flex items-center gap-2">
                    <span className="h-3 w-3 rounded bg-sky-500" /> Προπόνηση
                </span>
                <span className="inline-flex items-center gap-2">
                    <span className="h-3 w-3 rounded bg-amber-500" /> Αγώνας
                </span>
            </div>

            <div className="overflow-x-auto rounded-lg border border-ts-border bg-ts-surface">
                <div className="grid min-w-[960px]" style={{ gridTemplateColumns: `64px repeat(7, minmax(${laneNames.length > 1 ? laneNames.length * 90 : 110}px, 1fr))` }}>
                    <div className="border-b border-ts-border bg-ts-surface-2" />
                    {days.map((day) => (
                        <div key={day.iso} className="border-b border-l border-ts-border bg-ts-surface-2 px-2 py-2 text-center text-xs font-semibold text-ts-fg">
                            {formatDayHeader(day.date)}
                            {laneNames.length > 1 && (
                                <div className="mt-1 grid gap-1" style={{ gridTemplateColumns: `repeat(${laneNames.length}, 1fr)` }}>
                                    {laneNames.map((lane) => (
                                        <div key={lane} className="truncate text-[10px] font-normal text-ts-muted">
                                            {lane}
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    ))}
                    <div className="relative" style={{ height: gridHeight }}>
                        {HOURS.map((hour) => (
                            <div
                                key={hour}
                                className="absolute left-0 right-0 border-t border-ts-border px-1 text-[10px] text-ts-muted"
                                style={{ top: (hour - HOUR_START) * PX_PER_HOUR }}
                            >
                                {pad(hour)}:00
                            </div>
                        ))}
                    </div>
                    {days.map((day) => (
                        <div key={day.iso} className="relative border-l border-ts-border" style={{ height: gridHeight }}>
                            {HOURS.map((hour) => (
                                <div
                                    key={hour}
                                    className="absolute left-0 right-0 border-t border-ts-border/60"
                                    style={{ top: (hour - HOUR_START) * PX_PER_HOUR, height: PX_PER_HOUR }}
                                />
                            ))}
                            <div className="absolute inset-0 grid" style={{ gridTemplateColumns: `repeat(${laneNames.length}, 1fr)` }}>
                                {laneNames.map((lane) => (
                                    <div key={lane} className="relative border-l border-ts-border/40">
                                        {blocksFor(day, lane).map((block) => {
                                            const start = parseTimeToMinutes(block.start_time || block.starts_at);
                                            const end = parseTimeToMinutes(block.end_time || block.ends_at || block.start_time);
                                            const top = ((start - HOUR_START * 60) / 60) * PX_PER_HOUR;
                                            const height = Math.max(22, ((Math.max(end, start + 30) - start) / 60) * PX_PER_HOUR);
                                            const color =
                                                block.kind === 'match'
                                                    ? 'bg-amber-100 text-amber-900 border-amber-300'
                                                    : block.kind === 'training'
                                                      ? 'bg-sky-100 text-sky-900 border-sky-300'
                                                      : 'bg-emerald-50 text-emerald-900 border-emerald-300';
                                            return (
                                                <button
                                                    key={`${block.kind}-${block.id}`}
                                                    type="button"
                                                    className={`absolute left-0.5 right-0.5 overflow-hidden rounded border px-1 text-left text-[10px] ${color}`}
                                                    style={{ top, height }}
                                                    onClick={() => (canEdit && block.kind === 'slot' ? openEdit(block) : null)}
                                                >
                                                    <div className="font-semibold">{block.title || block.class_name}</div>
                                                    <div>
                                                        {block.start_time || block.starts_at}–{block.end_time || block.ends_at}
                                                    </div>
                                                </button>
                                            );
                                        })}
                                    </div>
                                ))}
                            </div>
                        </div>
                    ))}
                </div>
            </div>

            <Modal show={open} onClose={() => setOpen(false)} maxWidth="lg">
                <form className="space-y-3 p-4" onSubmit={submit}>
                    <h3 className="text-base font-semibold text-ts-fg">{editing ? 'Επεξεργασία ώρας' : 'Νέα Ώρα'}</h3>
                    <label className="block text-xs text-ts-muted">
                        Τμήμα
                        <select
                            className={`mt-1 ${field}`}
                            value={form.data.academy_class_id}
                            onChange={(e) => form.setData('academy_class_id', e.target.value)}
                        >
                            <option value="">—</option>
                            {classes.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="block text-xs text-ts-muted">
                        Ημέρα
                        <select
                            className={`mt-1 ${field}`}
                            value={form.data.weekday}
                            onChange={(e) => form.setData('weekday', Number(e.target.value))}
                        >
                            {WEEKDAY_ORDER.map((dow) => (
                                <option key={dow} value={dow}>
                                    {DAY_NAMES[dow]}
                                </option>
                            ))}
                        </select>
                    </label>
                    <div className="grid grid-cols-2 gap-2">
                        <label className="block text-xs text-ts-muted">
                            Έναρξη
                            <input
                                type="time"
                                className={`mt-1 ${field}`}
                                value={form.data.starts_at}
                                onChange={(e) => form.setData('starts_at', e.target.value)}
                            />
                        </label>
                        <label className="block text-xs text-ts-muted">
                            Λήξη
                            <input
                                type="time"
                                className={`mt-1 ${field}`}
                                value={form.data.ends_at}
                                onChange={(e) => form.setData('ends_at', e.target.value)}
                            />
                        </label>
                    </div>
                    <label className="block text-xs text-ts-muted">
                        Χώρος
                        <select
                            className={`mt-1 ${field}`}
                            value={form.data.facility_id}
                            onChange={(e) => form.setData('facility_id', e.target.value)}
                        >
                            <option value="">—</option>
                            {facilities.map((f) => (
                                <option key={f.id} value={f.id}>
                                    {f.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    {form.errors.facility_id ? (
                        <p className="text-sm text-rose-700">{form.errors.facility_id}</p>
                    ) : null}
                    <div className="flex justify-end gap-2">
                        {editing && (
                            <button
                                type="button"
                                className="text-sm text-rose-600"
                                onClick={() => {
                                    if (confirm('Διαγραφή ώρας;')) {
                                        router.delete(route(routes.destroy, editing.id), {
                                            onSuccess: () => setOpen(false),
                                        });
                                    }
                                }}
                            >
                                Διαγραφή
                            </button>
                        )}
                        <button type="button" className={btnSecondary} onClick={() => setOpen(false)}>
                            Άκυρο
                        </button>
                        <button type="submit" className={btnPrimary} disabled={form.processing}>
                            Αποθήκευση
                        </button>
                    </div>
                </form>
            </Modal>
        </AdminLayout>
    );
}
