import PlatformLayout from '@/Layouts/PlatformLayout';
import { Head, router, useForm } from '@inertiajs/react';

export default function LicensePackages({ packages }) {
    const form = useForm({ name: '', athlete_cap: 500 });

    return (
        <PlatformLayout title="Πακέτο αδειών" activeNav="packages">
            <Head title="Πακέτο αδειών" />
            <form
                className="mb-6 flex flex-wrap gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(route('platform.license-packages.store'), {
                        onSuccess: () => form.reset(),
                    });
                }}
            >
                <input
                    className="rounded border border-ts-border bg-ts-surface px-2 py-1.5 text-sm"
                    placeholder="Όνομα"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    required
                />
                <input
                    type="number"
                    className="rounded border border-ts-border bg-ts-surface px-2 py-1.5 text-sm"
                    value={form.data.athlete_cap}
                    onChange={(e) => form.setData('athlete_cap', e.target.value)}
                    required
                />
                <button type="submit" className="rounded bg-ts-accent px-3 py-1.5 text-sm text-ts-accent-fg">
                    Προσθήκη
                </button>
            </form>
            <ul className="space-y-2 text-sm">
                {packages.map((p) => (
                    <li
                        key={p.id}
                        className="flex flex-wrap items-center justify-between gap-2 rounded border border-ts-border px-3 py-2"
                    >
                        <span>
                            {p.name} — όριο {p.athlete_cap}
                        </span>
                        <button
                            type="button"
                            className="rounded border border-rose-200 px-2 py-1 text-xs text-rose-600"
                            onClick={() => {
                                if (confirm('Διαγραφή πακέτου;')) {
                                    router.delete(route('platform.license-packages.destroy', p.id));
                                }
                            }}
                        >
                            Διαγραφή
                        </button>
                    </li>
                ))}
            </ul>
        </PlatformLayout>
    );
}
