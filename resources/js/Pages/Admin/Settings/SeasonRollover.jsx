import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

const field = 'w-full rounded-md border border-ts-border bg-ts-surface px-2 py-1.5 text-sm text-ts-fg';

export default function SeasonRollover({
    seasons = [],
    sourceSeasonId = '',
    includeUnassigned = true,
    preview = {},
}) {
    const flash = usePage().props.flash;
    const form = useForm({
        source_season_id: sourceSeasonId || '',
        include_unassigned_classes: includeUnassigned,
        name: '',
        starts_on: '',
        ends_on: '',
        copy_classes: true,
        copy_rosters: true,
        copy_schedule: true,
        move_athletes: true,
        generate_fees: false,
        activate_new_season: true,
    });

    const refreshPreview = (next) => {
        router.get(
            route('admin.settings.seasons.rollover'),
            {
                source_season_id: next.source_season_id,
                include_unassigned_classes: next.include_unassigned_classes ? 1 : 0,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <AdminLayout title="Οδηγός νέας σεζόν">
            <Head title="Οδηγός νέας σεζόν" />
            <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold text-ts-fg">Οδηγός νέας σεζόν</h1>
                    <p className="text-sm text-ts-muted">
                        Αντιγράφει τμήματα, ρόστερ και πρόγραμμα στη νέα σεζόν. Το ιστορικό παρουσιών μένει στην προηγούμενη.
                    </p>
                </div>
                <Link href={route('admin.settings.index', { tab: 'seasons' })} className="text-sm text-ts-accent underline">
                    Πίσω στις σεζόν
                </Link>
            </div>

            {flash?.success ? (
                <div className="mb-4 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">
                    {flash.success}
                </div>
            ) : null}

            <form
                className="max-w-3xl space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!window.confirm('Να ανοίξει η νέα σεζόν με αυτές τις επιλογές;')) {
                        return;
                    }
                    form.post(route('admin.settings.seasons.rollover.store'));
                }}
            >
                <section className="space-y-3 rounded-lg border border-ts-border bg-ts-surface p-4">
                    <h2 className="font-semibold text-ts-fg">1. Από ποια σεζόν</h2>
                    <select
                        className={field}
                        value={form.data.source_season_id}
                        onChange={(event) => {
                            form.setData('source_season_id', event.target.value);
                            refreshPreview({ ...form.data, source_season_id: event.target.value });
                        }}
                    >
                        <option value="">Χωρίς σεζόν προέλευσης</option>
                        {seasons.map((season) => (
                            <option key={season.id} value={season.id}>
                                {season.name}
                                {season.is_active ? ' · ενεργή' : ''}
                            </option>
                        ))}
                    </select>
                    <label className="flex items-center gap-2 text-sm text-ts-fg">
                        <input
                            type="checkbox"
                            checked={form.data.include_unassigned_classes}
                            onChange={(event) => {
                                form.setData('include_unassigned_classes', event.target.checked);
                                refreshPreview({ ...form.data, include_unassigned_classes: event.target.checked });
                            }}
                        />
                        Συμπερίληψη τμημάτων που δεν ανήκουν σε σεζόν
                    </label>
                </section>

                <section className="space-y-3 rounded-lg border border-ts-border bg-ts-surface p-4">
                    <h2 className="font-semibold text-ts-fg">2. Νέα σεζόν</h2>
                    <input
                        required
                        className={field}
                        placeholder="Όνομα νέας σεζόν, π.χ. 2027-2028"
                        value={form.data.name}
                        onChange={(event) => form.setData('name', event.target.value)}
                    />
                    {form.errors.name ? <p className="text-sm text-rose-700">{form.errors.name}</p> : null}
                    <div className="grid gap-2 sm:grid-cols-2">
                        <input
                            type="date"
                            className={field}
                            value={form.data.starts_on}
                            onChange={(event) => form.setData('starts_on', event.target.value)}
                        />
                        <input
                            type="date"
                            className={field}
                            value={form.data.ends_on}
                            onChange={(event) => form.setData('ends_on', event.target.value)}
                        />
                    </div>
                </section>

                <section className="space-y-2 rounded-lg border border-ts-border bg-ts-surface p-4">
                    <h2 className="font-semibold text-ts-fg">3. Τι θα αντιγραφεί</h2>
                    <p className="text-sm text-ts-muted">
                        {preview.class_count || 0} τμήματα · {preview.athlete_count || 0} αθλητές ·{' '}
                        {preview.schedule_count || 0}{' '}
                        {Number(preview.schedule_count || 0) === 1 ? 'ώρα προγράμματος' : 'ώρες προγράμματος'} ·{' '}
                        {preview.template_count || 0} ενεργά πρότυπα χρέωσης
                    </p>
                    <ul className="max-h-48 space-y-1 overflow-y-auto text-sm text-ts-fg">
                        {(preview.classes || []).map((row) => (
                            <li key={row.id}>
                                {row.name}
                                {row.sport ? ` · ${row.sport}` : ''} · {row.athletes} αθλητές
                            </li>
                        ))}
                    </ul>
                    {[
                        ['copy_classes', 'Αντιγραφή τμημάτων'],
                        ['copy_rosters', 'Αντιγραφή αθλητών στα νέα τμήματα'],
                        ['copy_schedule', 'Αντιγραφή εβδομαδιαίου προγράμματος'],
                        ['move_athletes', 'Μεταφορά αθλητών από τα παλιά τμήματα'],
                        ['generate_fees', 'Δημιουργία χρεώσεων από τα ενεργά πρότυπα'],
                        ['activate_new_season', 'Ορισμός της νέας σεζόν ως ενεργής'],
                    ].map(([key, label]) => (
                        <label key={key} className="flex items-center gap-2 text-sm text-ts-fg">
                            <input
                                type="checkbox"
                                checked={!!form.data[key]}
                                onChange={(event) => form.setData(key, event.target.checked)}
                            />
                            {label}
                        </label>
                    ))}
                </section>

                <button
                    type="submit"
                    disabled={form.processing}
                    className="rounded-md bg-ts-accent px-4 py-2 text-sm text-ts-accent-fg disabled:opacity-50"
                >
                    {form.processing ? 'Άνοιγμα σεζόν…' : 'Άνοιγμα νέας σεζόν'}
                </button>
            </form>
        </AdminLayout>
    );
}
