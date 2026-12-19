import ActivityLogFeed from '@/Components/ActivityLogFeed';
import ActivityLogPager from '@/Components/ActivityLogPager';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

const field =
    'rounded-md border border-ts-border bg-ts-surface px-2 py-1.5 text-sm text-ts-fg';

export default function Index({
    club,
    groups = [],
    users = [],
    actions = [],
    filters = {},
    pagination = {},
}) {
    const [userId, setUserId] = useState(filters.user_id || '');
    const [action, setAction] = useState(filters.action || '');
    const [date, setDate] = useState(filters.date || '');
    const [q, setQ] = useState(filters.q || '');
    const [kind, setKind] = useState(filters.kind || '');

    const filterQuery = (patch = {}) => ({
        user_id: userId,
        action,
        date,
        q,
        kind,
        ...patch,
    });

    const apply = (patch = {}) => {
        router.get(route('admin.activity.index'), filterQuery(patch), {
            preserveState: true,
            replace: true,
        });
    };

    const exportCsv = () => {
        const params = new URLSearchParams(filterQuery());
        window.location.href = `${route('admin.activity.export')}?${params.toString()}`;
    };

    return (
        <AdminLayout title="Ημερολόγιο κινήσεων">
            <Head title="Ημερολόγιο κινήσεων" />

            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold text-ts-fg">Ημερολόγιο κινήσεων</h1>
                    <p className="mt-1 max-w-3xl text-sm text-ts-muted">
                        Αναλυτική καταγραφή κάθε κίνησης στον σύλλογο{' '}
                        <span className="font-medium text-ts-fg">{club?.name}</span>
                        : ποιος, πότε, τι άνοιξε και τι άλλαξε.
                    </p>
                </div>
                <Link
                    href={route('admin.settings.index', { tab: 'users' })}
                    className="rounded-md border border-ts-border px-3 py-1.5 text-sm text-ts-fg-soft hover:bg-ts-surface"
                >
                    ← Ρυθμίσεις
                </Link>
            </div>

            <form
                className="mb-6 grid gap-2 rounded-lg border border-ts-border bg-ts-surface p-3 sm:grid-cols-2 lg:grid-cols-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    apply();
                }}
            >
                <label className="text-xs text-ts-muted">
                    Χρήστης
                    <select
                        className={`mt-1 w-full ${field}`}
                        value={userId}
                        onChange={(e) => setUserId(e.target.value)}
                    >
                        <option value="">Όλοι</option>
                        {(users || []).map((u) => (
                            <option key={u.id} value={u.id}>
                                {u.name}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="text-xs text-ts-muted">
                    Είδος
                    <select
                        className={`mt-1 w-full ${field}`}
                        value={kind}
                        onChange={(e) => setKind(e.target.value)}
                    >
                        <option value="">Όλα</option>
                        <option value="change">Αλλαγές</option>
                        <option value="read">Αναγνώσεις</option>
                        <option value="export">Εξαγωγές</option>
                        <option value="failed">Αποτυχίες</option>
                        <option value="auth">Συνδέσεις</option>
                    </select>
                </label>
                <label className="text-xs text-ts-muted">
                    Κίνηση
                    <select
                        className={`mt-1 w-full ${field}`}
                        value={action}
                        onChange={(e) => setAction(e.target.value)}
                    >
                        <option value="">Όλες</option>
                        {(actions || []).map((a) => (
                            <option key={a} value={a}>
                                {a}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="text-xs text-ts-muted">
                    Ημερομηνία
                    <input
                        type="date"
                        className={`mt-1 w-full ${field}`}
                        value={date}
                        onChange={(e) => setDate(e.target.value)}
                    />
                </label>
                <label className="text-xs text-ts-muted lg:col-span-2">
                    Αναζήτηση
                    <input
                        type="search"
                        className={`mt-1 w-full ${field}`}
                        value={q}
                        placeholder="π.χ. ΠΑΡΑΒΟΛΑ, Παπαδόπουλος…"
                        onChange={(e) => setQ(e.target.value)}
                    />
                </label>
                <div className="flex flex-wrap items-end gap-2 sm:col-span-2 lg:col-span-5">
                    <button
                        type="submit"
                        className="rounded-md bg-ts-accent px-3 py-1.5 text-sm text-ts-accent-fg hover:bg-ts-accent-hover"
                    >
                        Εφαρμογή
                    </button>
                    <button
                        type="button"
                        className="rounded-md border border-ts-border px-3 py-1.5 text-sm text-ts-fg-soft"
                        onClick={() => {
                            setUserId('');
                            setAction('');
                            setDate('');
                            setQ('');
                            setKind('');
                            apply({ user_id: '', action: '', date: '', q: '', kind: '' });
                        }}
                    >
                        Καθαρισμός
                    </button>
                    <button
                        type="button"
                        className="rounded-md border border-ts-border px-3 py-1.5 text-sm font-medium text-ts-fg"
                        onClick={exportCsv}
                    >
                        Εξαγωγή CSV
                    </button>
                </div>
            </form>

            <ActivityLogFeed groups={groups} />
            <ActivityLogPager pagination={pagination} onPage={(page) => apply({ page })} />
        </AdminLayout>
    );
}
