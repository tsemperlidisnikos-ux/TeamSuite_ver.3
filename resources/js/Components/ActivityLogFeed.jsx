import { useState } from 'react';

export default function ActivityLogFeed({ groups = [] }) {
    const firstId = groups?.[0]?.items?.[0]?.id || null;
    const [selectedId, setSelectedId] = useState(firstId);
    const items = (groups || []).flatMap((group) => group.items || []);
    const selected = items.find((item) => item.id === selectedId) || items[0];

    if ((groups || []).length === 0) {
        return (
            <div className="rounded-lg border border-ts-border bg-ts-surface px-4 py-10 text-center text-sm text-ts-muted">
                Δεν υπάρχουν καταγραφές για τα επιλεγμένα φίλτρα.
            </div>
        );
    }

    return (
        <div className="grid gap-4 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,0.9fr)]">
            <div className="space-y-6">
                {(groups || []).map((group) => (
                    <section key={group.date}>
                        <h2 className="mb-2 border-b border-ts-border pb-1 text-sm font-semibold capitalize text-ts-fg">
                            {group.label}
                        </h2>
                        <ul className="divide-y divide-ts-border rounded-lg border border-ts-border bg-ts-surface">
                            {(group.items || []).map((item) => {
                                const active = item.id === selected?.id;
                                return (
                                    <li key={item.id}>
                                        <button
                                            type="button"
                                            onClick={() => setSelectedId(item.id)}
                                            className={`block w-full px-3 py-3 text-left sm:px-4 ${
                                                active ? 'bg-ts-accent/10' : 'hover:bg-ts-bg'
                                            }`}
                                        >
                                            <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                                <time className="font-mono text-xs tabular-nums text-ts-muted">
                                                    {item.time}
                                                </time>
                                                <span className="text-sm font-medium text-ts-fg">
                                                    {item.user_name}
                                                </span>
                                                {item.actor_role ? (
                                                    <span className="text-xs text-ts-muted">
                                                        [{item.actor_role}]
                                                    </span>
                                                ) : null}
                                                {item.impersonator_name ? (
                                                    <span className="text-xs text-amber-700">
                                                        (είσοδος από {item.impersonator_name})
                                                    </span>
                                                ) : null}
                                                <span className="rounded bg-ts-bg px-1.5 py-0.5 text-[11px] text-ts-muted">
                                                    {item.kind_label || item.action}
                                                </span>
                                            </div>
                                            <p className="mt-1 text-sm font-medium text-ts-fg">{item.summary}</p>
                                            <p className="mt-0.5 line-clamp-2 text-sm leading-relaxed text-ts-muted">
                                                {item.description}
                                            </p>
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                ))}
            </div>

            {selected ? (
                <aside className="h-fit rounded-lg border border-ts-border bg-ts-surface p-4 lg:sticky lg:top-4">
                    <p className="text-xs text-ts-muted">{selected.kind_label}</p>
                    <h2 className="mt-1 text-lg font-semibold text-ts-fg">{selected.summary}</h2>
                    <p className="mt-2 text-sm leading-relaxed text-ts-fg-soft">{selected.description}</p>
                    <dl className="mt-4 grid gap-2 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-xs text-ts-muted">Χρήστης</dt>
                            <dd>{selected.user_name}</dd>
                        </div>
                        <div>
                            <dt className="text-xs text-ts-muted">Ρόλος</dt>
                            <dd>{selected.actor_role || '—'}</dd>
                        </div>
                        <div>
                            <dt className="text-xs text-ts-muted">Ώρα</dt>
                            <dd>
                                {selected.date} {selected.time}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-ts-muted">IP</dt>
                            <dd>{selected.ip_address || '—'}</dd>
                        </div>
                        <div>
                            <dt className="text-xs text-ts-muted">Σελίδα</dt>
                            <dd className="break-all">{selected.path || '—'}</dd>
                        </div>
                        <div>
                            <dt className="text-xs text-ts-muted">Συσκευή</dt>
                            <dd className="break-all">{selected.user_agent || '—'}</dd>
                        </div>
                    </dl>
                    {(selected.changes || []).length > 0 ? (
                        <table className="mt-4 w-full text-left text-sm">
                            <thead>
                                <tr className="border-b border-ts-border text-xs text-ts-muted">
                                    <th className="py-1.5 pr-2 font-medium">Πεδίο</th>
                                    <th className="py-1.5 pr-2 font-medium">Πριν</th>
                                    <th className="py-1.5 font-medium">Μετά</th>
                                </tr>
                            </thead>
                            <tbody>
                                {selected.changes.map((change) => (
                                    <tr key={change.field} className="border-b border-ts-border">
                                        <td className="py-1.5 pr-2">{change.label || change.field}</td>
                                        <td className="py-1.5 pr-2">{change.before}</td>
                                        <td className="py-1.5">{change.after}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    ) : (
                        <p className="mt-4 text-sm text-ts-muted">
                            Δεν υπάρχουν πεδία πριν και μετά για αυτή την κίνηση.
                        </p>
                    )}
                    {selected.result ? (
                        <p className="mt-4 text-sm font-medium text-ts-fg">{selected.result}</p>
                    ) : null}
                </aside>
            ) : null}
        </div>
    );
}
