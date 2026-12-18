const DEFAULT_LABELS = {
    technique: 'Τεχνική',
    physical: 'Φυσική κατάσταση',
    tactical: 'Τακτική',
    attitude: 'Συμπεριφορά',
    effort: 'Προσπάθεια',
};

export function skillEntries(skills = {}, labels = DEFAULT_LABELS) {
    return Object.entries(labels)
        .map(([key, label]) => ({
            key,
            label,
            value: Number(skills?.[key] || 0) || null,
        }))
        .filter((row) => row.value >= 1 && row.value <= 5);
}

export function StarScore({ value, max = 5, size = 'md' }) {
    const n = Number(value) || 0;
    const cls = size === 'sm' ? 'text-xs' : 'text-sm';
    return (
        <span className={`${cls} tracking-tight text-amber-500`} aria-label={`${n}/${max}`}>
            {'★'.repeat(Math.max(0, Math.min(max, n)))}
            <span className="text-ts-muted">{'☆'.repeat(Math.max(0, max - n))}</span>
        </span>
    );
}

export function SkillBars({ skills = {}, labels = DEFAULT_LABELS, compact = false }) {
    const rows = skillEntries(skills, labels);
    if (rows.length === 0) {
        return null;
    }

    return (
        <div className={compact ? 'mt-1 space-y-1' : 'mt-2 space-y-1.5'}>
            {rows.map((row) => (
                <div key={row.key} className="flex items-center gap-2 text-xs">
                    <span className="w-28 shrink-0 truncate text-ts-muted">{row.label}</span>
                    <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-ts-bg">
                        <div
                            className="h-full rounded-full bg-ts-accent"
                            style={{ width: `${(row.value / 5) * 100}%` }}
                        />
                    </div>
                    <span className="w-6 text-right tabular-nums text-ts-fg">{row.value}</span>
                </div>
            ))}
        </div>
    );
}

export function SkillInputs({ values = {}, labels = DEFAULT_LABELS, onChange, inputClass }) {
    return (
        <div className="grid gap-2 sm:grid-cols-2">
            {Object.entries(labels).map(([key, label]) => (
                <label key={key} className="block text-xs text-ts-muted">
                    {label}
                    <select
                        className={inputClass || 'mt-1 w-full rounded-md border border-ts-border bg-ts-surface px-2 py-1.5 text-sm text-ts-fg'}
                        value={values[key] || ''}
                        onChange={(e) => onChange(key, e.target.value)}
                    >
                        <option value="">—</option>
                        {[1, 2, 3, 4, 5].map((n) => (
                            <option key={n} value={String(n)}>
                                {n} / 5
                            </option>
                        ))}
                    </select>
                </label>
            ))}
        </div>
    );
}

export function ProgressReportCard({
    report,
    labels = DEFAULT_LABELS,
    athleteName = null,
    onDelete = null,
}) {
    const title = report.title || 'Αξιολόγηση';
    const dateLabel = report.report_date
        ? new Date(`${report.report_date}T12:00:00`).toLocaleDateString('el-GR', {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
          })
        : '—';

    return (
        <li className="rounded-lg border border-ts-border bg-ts-surface px-3 py-2.5">
            <div className="flex items-start justify-between gap-2">
                <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                        <strong className="text-sm text-ts-fg">{title}</strong>
                        {report.rating ? <StarScore value={report.rating} size="sm" /> : null}
                    </div>
                    <p className="mt-0.5 text-xs text-ts-muted">
                        {dateLabel}
                        {athleteName ? ` · ${athleteName}` : ''}
                        {report.author ? ` · ${report.author}` : ''}
                        {report.visible_to_family === false ? ' · ιδιωτική' : ''}
                    </p>
                </div>
                {onDelete ? (
                    <button
                        type="button"
                        className="shrink-0 text-xs text-ts-muted hover:text-rose-600"
                        onClick={onDelete}
                    >
                        Διαγραφή
                    </button>
                ) : null}
            </div>
            <SkillBars skills={report.skills || {}} labels={labels} compact />
            {report.body ? <p className="mt-2 text-sm text-ts-fg">{report.body}</p> : null}
        </li>
    );
}
