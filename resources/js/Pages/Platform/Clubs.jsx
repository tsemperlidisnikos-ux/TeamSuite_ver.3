import PlatformLayout from '@/Layouts/PlatformLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

function UsagePeriodEditor({ club }) {
    const [startsOn, setStartsOn] = useState(club.usage_starts_on || '');
    const [endsOn, setEndsOn] = useState(club.usage_ends_on || '');

    const save = () => {
        router.patch(
            route('platform.clubs.usage', club.id),
            {
                usage_starts_on: startsOn || null,
                usage_ends_on: endsOn || null,
            },
            { preserveScroll: true },
        );
    };

    return (
        <div className="min-w-[16rem] space-y-1">
            <div className="flex flex-wrap items-center gap-2">
                <label className="text-xs text-ts-muted">
                    Από
                    <input
                        type="date"
                        className="ms-1 rounded border border-ts-border bg-ts-surface px-2 py-1 text-sm text-ts-fg"
                        value={startsOn}
                        onChange={(e) => setStartsOn(e.target.value)}
                    />
                </label>
                <label className="text-xs text-ts-muted">
                    Έως
                    <input
                        type="date"
                        className="ms-1 rounded border border-ts-border bg-ts-surface px-2 py-1 text-sm text-ts-fg"
                        value={endsOn}
                        onChange={(e) => setEndsOn(e.target.value)}
                    />
                </label>
                <button type="button" className="text-ts-accent" onClick={save}>
                    Αποθήκευση
                </button>
            </div>
            <p className={`text-xs ${club.usage_warning || club.usage_read_only ? 'text-amber-700' : 'text-ts-muted'}`}>
                {!club.usage_starts_on && !club.usage_ends_on
                    ? 'Χωρίς όριο ημερομηνιών'
                    : club.usage_warning
                      ? club.usage_days_remaining === 0
                        ? 'Λήγει σήμερα'
                        : club.usage_days_remaining === 1
                          ? 'Λήγει αύριο'
                          : `Λήγει σε ${club.usage_days_remaining} ημέρες`
                      : club.usage_read_only
                        ? 'Μόνο ανάγνωση'
                        : club.usage_open
                          ? 'Εντός περιόδου χρήσης'
                          : 'Εκτός περιόδου χρήσης'}
            </p>
        </div>
    );
}

export default function Clubs({ clubs, packages = [] }) {
    const page = usePage();
    const currentId = page.props.auth?.user?.active_club_id;
    const usageError = page.props.errors?.usage_ends_on || page.props.errors?.usage_starts_on;

    const assignLicense = (clubId, licensePackageId) => {
        router.patch(
            route('platform.clubs.license', clubId),
            { license_package_id: licensePackageId || null },
            { preserveScroll: true },
        );
    };

    return (
        <PlatformLayout title="Σύλλογοι" activeNav="clubs">
            <Head title="Σύλλογοι" />
            {usageError ? (
                <p className="mb-3 text-sm text-rose-600">{usageError}</p>
            ) : null}
            <div className="overflow-x-auto rounded-lg border border-ts-border bg-ts-surface">
                <table className="min-w-full text-sm">
                    <thead className="text-left text-[11px] uppercase tracking-wide text-ts-muted">
                        <tr>
                            <th className="px-3 py-3">Όνομα</th>
                            <th className="px-3 py-3">Slug</th>
                            <th className="px-3 py-3">Πακέτο αδειών</th>
                            <th className="px-3 py-3">Χρήση εφαρμογής</th>
                            <th className="px-3 py-3">Αθλητές</th>
                            <th className="px-3 py-3">Κατάσταση</th>
                            <th className="px-3 py-3">Ενέργειες</th>
                        </tr>
                    </thead>
                    <tbody>
                        {clubs.map((c) => (
                            <tr key={c.id} className="border-t border-ts-border">
                                <td className="px-3 py-3 text-ts-fg">
                                    {c.name}
                                    {c.id === currentId && (
                                        <span className="ms-2 rounded bg-emerald-900/40 px-1.5 py-0.5 text-[10px] text-emerald-800">
                                            ενεργός
                                        </span>
                                    )}
                                </td>
                                <td className="px-3 py-3 text-ts-muted">{c.slug}</td>
                                <td className="px-3 py-3">
                                    <select
                                        className="min-w-[20rem] max-w-[28rem] w-full rounded border border-ts-border bg-ts-surface px-2 py-1.5 text-sm text-ts-fg"
                                        value={c.license_package_id || ''}
                                        onChange={(e) => assignLicense(c.id, e.target.value)}
                                    >
                                        <option value="">Χωρίς πακέτο</option>
                                        {packages.map((p) => (
                                            <option key={p.id} value={p.id}>
                                                {p.name} ({p.athlete_cap})
                                            </option>
                                        ))}
                                    </select>
                                </td>
                                <td className="px-3 py-3">
                                    <UsagePeriodEditor
                                        key={`${c.id}-${c.usage_starts_on || ''}-${c.usage_ends_on || ''}`}
                                        club={c}
                                    />
                                </td>
                                <td className="px-3 py-3 text-ts-fg-soft">
                                    <div className="leading-snug">
                                        <div>
                                            <span className="font-medium text-ts-fg">
                                                {c.athletes_active_count ?? 0}
                                            </span>{' '}
                                            ενεργοί
                                        </div>
                                        <div className="text-xs text-ts-muted">
                                            {c.athletes_count ?? 0} εγγεγραμμένοι
                                            {c.athlete_cap ? ` / όριο ${c.athlete_cap}` : ''}
                                        </div>
                                    </div>
                                </td>
                                <td className="px-3 py-3">
                                    {c.is_active ? 'Ενεργός' : 'Ανενεργός'}
                                </td>
                                <td className="px-3 py-3">
                                    <div className="flex flex-wrap gap-2">
                                        {c.id !== currentId && (
                                            <button
                                                type="button"
                                                className="text-ts-accent"
                                                onClick={() =>
                                                    router.post(route('platform.clubs.activate', c.id))
                                                }
                                            >
                                                Ενεργοποίηση
                                            </button>
                                        )}
                                        {c.id !== currentId && (
                                            <button
                                                type="button"
                                                className="text-rose-400"
                                                onClick={() => {
                                                    if (confirm(`Διαγραφή συλλόγου «${c.name}»;`)) {
                                                        router.delete(
                                                            route('platform.clubs.destroy', c.id),
                                                        );
                                                    }
                                                }}
                                            >
                                                Διαγραφή συλλόγου
                                            </button>
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </PlatformLayout>
    );
}
