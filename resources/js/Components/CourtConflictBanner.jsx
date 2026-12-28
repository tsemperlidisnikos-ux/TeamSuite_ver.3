import { Link } from '@inertiajs/react';

function formatDay(iso) {
    if (!iso) {
        return '';
    }
    const [year, month, day] = String(iso).slice(0, 10).split('-');
    if (!year || !month || !day) {
        return String(iso);
    }

    return `${day}/${month}/${year}`;
}

export default function CourtConflictBanner({ conflicts = [], href = null, hrefLabel = 'Άνοιγμα ημερολογίου' }) {
    if (!conflicts.length) {
        return null;
    }

    const visible = conflicts.slice(0, 6);

    return (
        <div className="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <p className="font-medium">
                    {conflicts.length === 1
                        ? '1 σύγκρουση γηπέδου ανάμεσα σε προπόνηση και ενοικίαση'
                        : `${conflicts.length} συγκρούσεις γηπέδου ανάμεσα σε προπόνηση και ενοικίαση`}
                </p>
                {href ? (
                    <Link href={href} className="font-semibold text-teal-700 underline-offset-2 hover:underline">
                        {hrefLabel}
                    </Link>
                ) : null}
            </div>
            <ul className="mt-2 space-y-2">
                {visible.map((conflict) => (
                    <li key={`${conflict.rental_id}-${conflict.training_start}-${conflict.facility_name}`}>
                        <p>
                            {formatDay(conflict.date)} · {conflict.facility_name} · {conflict.start_time}–
                            {conflict.end_time}: {conflict.training_label} ({conflict.training_start}–
                            {conflict.training_end}) και {conflict.rental_label}
                        </p>
                        {conflict.suggestions?.length ? (
                            <p className="text-amber-900">Πρόταση: {conflict.suggestions.join(' · ')}</p>
                        ) : (
                            <p className="text-amber-900">Δεν βρέθηκε ελεύθερο γήπεδο ή ώρα για πρόταση.</p>
                        )}
                    </li>
                ))}
            </ul>
            {conflicts.length > visible.length ? (
                <p className="mt-2 text-amber-900">και άλλες {conflicts.length - visible.length} συγκρούσεις.</p>
            ) : null}
        </div>
    );
}
