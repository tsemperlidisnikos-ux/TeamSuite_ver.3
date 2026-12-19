import AdminLayout from '@/Layouts/AdminLayout';
import { athleteDisplayName, formatDate, formatLongDate, formatTimeRange, initials } from '@/lib/portalFormat';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';

export default function CoachHome({
    coach,
    classes = [],
    trainings = [],
    announcements = [],
    classes_count = 0,
    athlete_count = 0,
    roster_by_class = {},
    attendance_today = {},
    attendance_date,
    today,
    missing_attendance_count = 0,
}) {
    const flash = usePage().props.flash;
    const [classId, setClassId] = useState(classes[0]?.id || '');
    const [date, setDate] = useState(attendance_date || today);
    const [overrides, setOverrides] = useState({});
    const [saving, setSaving] = useState(false);

    const activeClassId = classes.some((item) => item.id === classId) ? classId : classes[0]?.id || '';
    const roster = roster_by_class[activeClassId] || [];
    const marks = attendance_today[activeClassId] || {};

    const upcoming = useMemo(
        () => trainings.filter((item) => !item.starts_at || item.starts_at.slice(0, 10) >= today).slice(0, 5),
        [trainings, today],
    );
    const nextTraining = upcoming[0] || null;
    const recentAnnouncements = announcements.slice(0, 4);

    const isPresent = (athleteId) => {
        if (Object.prototype.hasOwnProperty.call(overrides, athleteId)) {
            return overrides[athleteId];
        }
        return marks[athleteId] === 'present';
    };

    const changeDate = (nextDate) => {
        setDate(nextDate);
        setOverrides({});
        router.get(route('dashboard'), { date: nextDate }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const saveAttendance = () => {
        if (!activeClassId) {
            return;
        }
        setSaving(true);
        router.post(
            route('portal.coach.attendance'),
            {
                class_id: activeClassId,
                date,
                marks: roster.map((athlete) => ({
                    athlete_id: athlete.id,
                    status: isPresent(athlete.id) ? 'present' : 'absent',
                })),
            },
            {
                preserveScroll: true,
                onFinish: () => setSaving(false),
                onSuccess: () => setOverrides({}),
            },
        );
    };

    return (
        <AdminLayout title="Αρχική">
            <Head title="Αρχική" />

            <div className="mb-5 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold text-ts-fg">Καλωσήρθες, Coach!</h1>
                    <p className="text-sm text-ts-muted">Αρχική επισκόπηση</p>
                </div>
                <div className="text-right">
                    <span className="inline-flex rounded-full bg-ts-accent/15 px-3 py-1 text-xs font-medium text-ts-accent">
                        Προπονητής
                    </span>
                    <div className="mt-1 text-sm text-ts-muted">{formatLongDate(new Date())}</div>
                </div>
            </div>

            {flash?.success ? (
                <div className="mb-4 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">
                    {flash.success}
                </div>
            ) : null}
            {flash?.error ? (
                <div className="mb-4 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800">
                    {flash.error}
                </div>
            ) : null}

            {!coach ? (
                <section className="mb-4 rounded-lg border border-ts-border bg-ts-surface p-4 text-sm text-rose-700">
                    Ο λογαριασμός δεν είναι συνδεδεμένος με καρτέλα προπονητή. Ζητήστε από τον διαχειριστή να ορίσει τη σύνδεση.
                </section>
            ) : null}

            {coach && missing_attendance_count > 0 ? (
                <section className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3">
                    <p className="text-sm font-medium text-amber-950">{missing_attendance_count} προπονήσεις χωρίς παρουσίες</p>
                    <a href="#attendance" className="rounded-md bg-amber-600 px-3 py-1.5 text-sm text-white hover:bg-amber-500">
                        Καταγραφή τώρα
                    </a>
                </section>
            ) : null}

            {coach ? (
                <>
                    <div className="mb-4 grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                        <StatCard
                            label="Τα Τμήματά μου"
                            value={`${classes_count} ενεργά τμήματα`}
                            href={route('admin.classes.index')}
                            link="Προβολή τμημάτων"
                        />
                        <StatCard
                            label="Επόμενη Προπόνηση"
                            value={
                                nextTraining
                                    ? `${formatDate(nextTraining.starts_at)}, ${formatTimeRange(nextTraining.starts_at, nextTraining.ends_at)}`
                                    : '—'
                            }
                            hint={nextTraining?.location || '—'}
                            href={route('admin.schedule.index')}
                            link="Προβολή προγράμματος"
                        />
                        <StatCard
                            label="Ανακοινώσεις"
                            value={`${recentAnnouncements.length} πρόσφατες`}
                            href={route('admin.announcements.index')}
                            link="Προβολή όλων"
                        />
                        <StatCard
                            label="Συνολικοί Αθλητές"
                            value={`${athlete_count} σε όλα τα τμήματα`}
                            href={route('admin.athletes.index')}
                            link="Προβολή αθλητών"
                        />
                    </div>

                    <div className="grid gap-4 xl:grid-cols-[minmax(0,1.4fr)_minmax(16rem,0.8fr)]">
                        <section id="attendance" className="rounded-lg border border-ts-border bg-ts-surface p-4">
                            <div className="mb-3 flex flex-wrap items-end justify-between gap-3">
                                <h2 className="text-base font-semibold text-ts-fg">Τα Τμήματά μου — Απουσίες / Παρουσίες</h2>
                                <div className="flex flex-wrap gap-2">
                                    <select
                                        className="rounded-md border border-ts-border bg-ts-bg px-2 py-1.5 text-sm"
                                        value={activeClassId}
                                        onChange={(e) => {
                                            setClassId(e.target.value);
                                            setOverrides({});
                                        }}
                                    >
                                        {classes.map((item) => (
                                            <option key={item.id} value={item.id}>
                                                {item.name}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        type="date"
                                        className="rounded-md border border-ts-border bg-ts-bg px-2 py-1.5 text-sm"
                                        value={date}
                                        onChange={(e) => changeDate(e.target.value)}
                                    />
                                </div>
                            </div>

                            {classes.length === 0 ? (
                                <p className="text-sm text-ts-muted">Δεν βρέθηκαν τμήματα συνδεδεμένα με τον λογαριασμό σας.</p>
                            ) : roster.length === 0 ? (
                                <p className="text-sm text-ts-muted">Δεν υπάρχουν ενεργοί αθλητές στο τμήμα.</p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="min-w-full text-sm">
                                        <thead>
                                            <tr className="border-b border-ts-border text-left text-xs uppercase tracking-wide text-ts-muted">
                                                <th className="py-2 pr-3">Αθλητής</th>
                                                <th className="py-2">Παρουσία</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {roster.map((athlete) => {
                                                const name = athleteDisplayName(athlete);
                                                const present = isPresent(athlete.id);
                                                return (
                                                    <tr key={athlete.id} className="border-b border-ts-border/70">
                                                        <td className="py-2 pr-3">
                                                            <span className="mr-2 inline-flex h-7 w-7 items-center justify-center rounded-full bg-ts-hover text-[11px] font-semibold">
                                                                {initials(name)}
                                                            </span>
                                                            {name}
                                                        </td>
                                                        <td className="py-2">
                                                            <button
                                                                type="button"
                                                                className={`rounded-full px-3 py-1 text-xs font-medium ${
                                                                    present
                                                                        ? 'bg-emerald-600 text-white'
                                                                        : 'bg-ts-hover text-ts-fg'
                                                                }`}
                                                                onClick={() =>
                                                                    setOverrides((prev) => ({
                                                                        ...prev,
                                                                        [athlete.id]: !present,
                                                                    }))
                                                                }
                                                            >
                                                                {present ? 'Παρουσία' : 'Απουσία'}
                                                            </button>
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            )}

                            <div className="mt-4 flex flex-wrap items-center gap-3">
                                <button
                                    type="button"
                                    disabled={saving || !activeClassId || roster.length === 0}
                                    onClick={saveAttendance}
                                    className="rounded-md bg-ts-accent px-3 py-1.5 text-sm font-medium text-ts-accent-fg disabled:opacity-60"
                                >
                                    {saving ? 'Αποθήκευση…' : 'Αποθήκευση Παρουσιών'}
                                </button>
                                <Link href={route('admin.athletes.index')} className="text-sm text-ts-accent hover:underline">
                                    Προβολή όλων των αθλητών
                                </Link>
                            </div>
                        </section>

                        <aside className="space-y-4">
                            <section className="rounded-lg border border-ts-border bg-ts-surface p-4">
                                <h2 className="mb-3 text-base font-semibold text-ts-fg">Προσεχείς Προπονήσεις</h2>
                                {upcoming.length === 0 ? (
                                    <p className="text-sm text-ts-muted">Δεν υπάρχουν προσεχείς προπονήσεις.</p>
                                ) : (
                                    <ul className="space-y-3">
                                        {upcoming.map((item) => {
                                            const starts = item.starts_at ? new Date(item.starts_at) : null;
                                            const day = starts && !Number.isNaN(starts.getTime())
                                                ? starts.toLocaleDateString('el-GR', { weekday: 'short' })
                                                : '';
                                            const dateLabel = starts && !Number.isNaN(starts.getTime())
                                                ? `${starts.getDate()}/${String(starts.getMonth() + 1).padStart(2, '0')}`
                                                : '';
                                            return (
                                                <li key={item.id}>
                                                    <div className="text-sm font-semibold text-ts-fg">
                                                        {day} {dateLabel}
                                                    </div>
                                                    <div className="text-sm text-ts-fg">{formatTimeRange(item.starts_at, item.ends_at)}</div>
                                                    <div className="text-xs text-ts-muted">
                                                        {item.class_name || 'Προπόνηση'} · {item.location || '—'}
                                                    </div>
                                                </li>
                                            );
                                        })}
                                    </ul>
                                )}
                                <Link href={route('admin.schedule.index')} className="mt-3 inline-block text-sm text-ts-accent hover:underline">
                                    Προβολή πλήρους προγράμματος
                                </Link>
                            </section>

                            <section className="rounded-lg border border-ts-border bg-ts-surface p-4">
                                <h2 className="mb-3 text-base font-semibold text-ts-fg">Τελευταίες Ανακοινώσεις</h2>
                                {recentAnnouncements.length === 0 ? (
                                    <p className="text-sm text-ts-muted">Δεν υπάρχουν ανακοινώσεις.</p>
                                ) : (
                                    <ul className="space-y-3">
                                        {recentAnnouncements.map((item) => (
                                            <li key={item.id}>
                                                <div className="text-sm font-medium text-ts-fg">{item.title}</div>
                                                <div className="text-xs text-ts-muted">{formatDate(item.published_at)}</div>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <Link href={route('admin.announcements.index')} className="mt-3 inline-block text-sm text-ts-accent hover:underline">
                                    Προβολή όλων των ανακοινώσεων
                                </Link>
                            </section>
                        </aside>
                    </div>
                </>
            ) : null}
        </AdminLayout>
    );
}

function StatCard({ label, value, hint, href, link }) {
    return (
        <article className="rounded-lg border border-ts-border bg-ts-surface p-4">
            <div className="text-xs uppercase tracking-wide text-ts-muted">{label}</div>
            <div className="mt-1 text-lg font-semibold text-ts-fg">{value}</div>
            {hint ? <div className="text-xs text-ts-muted">{hint}</div> : null}
            <Link href={href} className="mt-2 inline-block text-sm text-ts-accent hover:underline">
                {link}
            </Link>
        </article>
    );
}
