import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

const FILTERS = [
    { id: 'pending', label: 'Σε έλεγχο' },
    { id: 'approved', label: 'Εγκεκριμένα' },
    { id: 'rejected', label: 'Απορριφθέντα' },
    { id: 'all', label: 'Όλα' },
];

export default function Index({ rows = [], filters = {}, pending_count: pendingCount = 0 }) {
    const flash = usePage().props.flash;
    const [notes, setNotes] = useState({});
    const [expires, setExpires] = useState({});

    const review = (id, status) => {
        router.post(
            route('admin.athlete-documents.review', id),
            {
                status,
                review_note: notes[id] || '',
                expires_on: expires[id] || '',
            },
            { preserveScroll: true },
        );
    };

    return (
        <AdminLayout title="Έγγραφα αθλητών">
            <Head title="Έγγραφα αθλητών" />
            <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold text-ts-fg">Έγγραφα αθλητών</h1>
                    <p className="text-sm text-ts-muted">
                        Έλεγχος αρχείων που ανέβασαν οι γονείς. Σε αναμονή: {pendingCount}
                    </p>
                </div>
                <Link href={route('admin.athletes.index')} className="text-sm text-ts-accent underline">
                    Πίσω στους αθλητές
                </Link>
            </div>

            {flash?.success ? (
                <div className="mb-4 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">
                    {flash.success}
                </div>
            ) : null}

            <div className="mb-4 flex flex-wrap gap-2">
                {FILTERS.map((filter) => (
                    <button
                        key={filter.id}
                        type="button"
                        className={`rounded-md px-3 py-1.5 text-sm ${
                            filters.status === filter.id
                                ? 'bg-ts-accent text-ts-accent-fg'
                                : 'border border-ts-border bg-ts-surface text-ts-fg'
                        }`}
                        onClick={() =>
                            router.get(route('admin.athlete-documents.index'), { status: filter.id }, { preserveState: true })
                        }
                    >
                        {filter.label}
                    </button>
                ))}
            </div>

            <div className="space-y-3">
                {rows.map((row) => (
                    <article key={row.id} className="rounded-lg border border-ts-border bg-ts-surface p-4">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <div className="font-medium text-ts-fg">
                                    {row.athlete_url ? (
                                        <Link href={row.athlete_url} className="underline">
                                            {row.athlete_name}
                                        </Link>
                                    ) : (
                                        row.athlete_name
                                    )}
                                </div>
                                <div className="text-sm text-ts-muted">
                                    {row.kind_label} · {row.status_label}
                                    {row.expires_on ? ` · λήξη ${row.expires_on}` : ''}
                                </div>
                                <a href={row.file_url} target="_blank" rel="noreferrer" className="text-sm text-ts-accent underline">
                                    {row.original_name}
                                </a>
                            </div>
                            {row.status === 'pending' ? (
                                <div className="flex gap-2">
                                    <button
                                        type="button"
                                        className="rounded-md bg-teal-700 px-3 py-1.5 text-sm text-white"
                                        onClick={() => review(row.id, 'approved')}
                                    >
                                        Έγκριση
                                    </button>
                                    <button
                                        type="button"
                                        className="rounded-md border border-rose-300 px-3 py-1.5 text-sm text-rose-700"
                                        onClick={() => review(row.id, 'rejected')}
                                    >
                                        Απόρριψη
                                    </button>
                                </div>
                            ) : null}
                        </div>
                        {row.status === 'pending' ? (
                            <div className="mt-3 grid gap-2 sm:grid-cols-2">
                                {row.kind === 'health_card' ? (
                                    <input
                                        type="date"
                                        className="rounded-md border border-ts-border bg-ts-surface px-2 py-1.5 text-sm"
                                        value={expires[row.id] ?? row.expires_on ?? ''}
                                        onChange={(event) =>
                                            setExpires((current) => ({ ...current, [row.id]: event.target.value }))
                                        }
                                    />
                                ) : null}
                                <input
                                    type="text"
                                    placeholder="Σημείωση ελέγχου"
                                    className="rounded-md border border-ts-border bg-ts-surface px-2 py-1.5 text-sm"
                                    value={notes[row.id] || ''}
                                    onChange={(event) =>
                                        setNotes((current) => ({ ...current, [row.id]: event.target.value }))
                                    }
                                />
                            </div>
                        ) : row.review_note ? (
                            <p className="mt-2 text-sm text-ts-muted">{row.review_note}</p>
                        ) : null}
                    </article>
                ))}
                {rows.length === 0 ? (
                    <p className="rounded-lg border border-ts-border bg-ts-surface p-6 text-center text-sm text-ts-muted">
                        Δεν υπάρχουν έγγραφα σε αυτή την προβολή.
                    </p>
                ) : null}
            </div>
        </AdminLayout>
    );
}
