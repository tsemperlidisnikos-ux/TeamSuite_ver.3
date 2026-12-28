import { router, useForm, usePoll } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

function formatWhen(iso) {
    if (!iso) {
        return '';
    }

    try {
        return new Intl.DateTimeFormat('el-GR', {
            timeZone: 'Europe/Athens',
            day: '2-digit',
            month: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
        }).format(new Date(iso));
    } catch {
        return '';
    }
}

export default function SupportChatPanel({
    threads = [],
    thread = null,
    topics = [],
    listHref,
    threadHref,
    createRoute = null,
    replyRoute,
    closeRoute,
    deleteRoute = null,
    showClub = false,
    emptyLabel = 'Καμία συνομιλία ακόμα.',
}) {
    usePoll(5000, { only: ['threads', 'thread'] });

    const createForm = useForm({
        topic: topics[0]?.id || 'other',
        subject: '',
        body: '',
    });
    const replyForm = useForm({ body: '' });
    const bottomRef = useRef(null);

    useEffect(() => {
        bottomRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, [thread?.id, thread?.messages?.length]);

    return (
        <div className="grid gap-4 lg:grid-cols-[minmax(240px,320px)_1fr]">
            <aside className="rounded-lg border border-ts-border bg-ts-surface">
                <div className="border-b border-ts-border px-3 py-2 text-sm font-medium text-ts-fg">
                    Συνομιλίες
                </div>
                <div className="max-h-[70vh] overflow-y-auto">
                    {threads.map((item) => (
                        <button
                            key={item.id}
                            type="button"
                            onClick={() => router.get(threadHref(item.id))}
                            className={`block w-full border-b border-ts-border px-3 py-2 text-left ${
                                thread?.id === item.id ? 'bg-ts-accent/10' : 'hover:bg-ts-bg'
                            }`}
                        >
                            <div className="flex items-start justify-between gap-2">
                                <div className="min-w-0">
                                    {showClub && (
                                        <div className="truncate text-[11px] uppercase tracking-wide text-ts-muted">
                                            {item.club_name}
                                        </div>
                                    )}
                                    <div className="truncate text-sm font-medium text-ts-fg">
                                        {item.subject}
                                    </div>
                                    <div className="truncate text-xs text-ts-muted">
                                        {item.topic_label}
                                        {item.last_message ? ` · ${item.last_message}` : ''}
                                    </div>
                                </div>
                                {item.unread && (
                                    <span className="mt-1 h-2 w-2 shrink-0 rounded-full bg-rose-500" />
                                )}
                            </div>
                        </button>
                    ))}
                    {!threads.length && (
                        <p className="px-3 py-6 text-sm text-ts-muted">{emptyLabel}</p>
                    )}
                </div>
            </aside>

            <section className="rounded-lg border border-ts-border bg-ts-surface">
                {thread ? (
                    <div className="flex min-h-[70vh] flex-col">
                        <div className="flex flex-wrap items-start justify-between gap-2 border-b border-ts-border px-4 py-3">
                            <div>
                                {showClub && (
                                    <div className="text-xs text-ts-muted">{thread.club_name}</div>
                                )}
                                <h2 className="text-base font-semibold text-ts-fg">{thread.subject}</h2>
                                <p className="text-xs text-ts-muted">
                                    {thread.topic_label}
                                    {thread.status === 'closed' ? ' · Κλειστή' : ''}
                                </p>
                            </div>
                            <div className="flex gap-2">
                                <button
                                    type="button"
                                    className="rounded-md border border-ts-border px-2 py-1 text-xs text-ts-fg-soft"
                                    onClick={() => router.get(listHref)}
                                >
                                    Λίστα
                                </button>
                                {thread.status !== 'closed' && (
                                    <button
                                        type="button"
                                        className="rounded-md border border-ts-border px-2 py-1 text-xs text-ts-fg-soft"
                                        onClick={() => router.post(closeRoute(thread.id))}
                                    >
                                        Κλείσιμο
                                    </button>
                                )}
                                {deleteRoute && (
                                    <button
                                        type="button"
                                        className="rounded-md border border-rose-200 px-2 py-1 text-xs text-rose-600"
                                        onClick={() => {
                                            if (confirm('Διαγραφή συνομιλίας;')) {
                                                router.delete(deleteRoute(thread.id));
                                            }
                                        }}
                                    >
                                        Διαγραφή
                                    </button>
                                )}
                            </div>
                        </div>
                        <div className="flex-1 space-y-3 overflow-y-auto px-4 py-3">
                            {(thread.messages || []).map((message) => (
                                <div
                                    key={message.id}
                                    className={`max-w-[85%] rounded-lg px-3 py-2 text-sm ${
                                        message.mine
                                            ? 'ms-auto bg-ts-accent text-ts-accent-fg'
                                            : 'bg-ts-bg text-ts-fg'
                                    }`}
                                >
                                    <div className="mb-1 text-[11px] opacity-80">
                                        {message.author_name}
                                        {message.from_platform ? ' · Πλατφόρμα' : ''}
                                        {message.created_at ? ` · ${formatWhen(message.created_at)}` : ''}
                                    </div>
                                    <div className="whitespace-pre-wrap">{message.body}</div>
                                </div>
                            ))}
                            <div ref={bottomRef} />
                        </div>
                        <form
                            className="border-t border-ts-border p-3"
                            onSubmit={(event) => {
                                event.preventDefault();
                                replyForm.post(replyRoute(thread.id), {
                                    preserveScroll: true,
                                    onSuccess: () => replyForm.reset('body'),
                                });
                            }}
                        >
                            <textarea
                                className="min-h-24 w-full rounded-md border border-ts-border bg-ts-bg px-3 py-2 text-sm"
                                placeholder="Γράψτε μήνυμα..."
                                value={replyForm.data.body}
                                onChange={(event) => replyForm.setData('body', event.target.value)}
                            />
                            {replyForm.errors.body && (
                                <p className="mt-1 text-xs text-rose-600">{replyForm.errors.body}</p>
                            )}
                            <button
                                type="submit"
                                disabled={replyForm.processing}
                                className="mt-2 rounded-md bg-ts-accent px-3 py-1.5 text-sm text-ts-accent-fg disabled:opacity-60"
                            >
                                Αποστολή
                            </button>
                        </form>
                    </div>
                ) : createRoute ? (
                    <form
                        className="space-y-3 p-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            createForm.post(createRoute, {
                                onSuccess: () => createForm.reset('subject', 'body'),
                            });
                        }}
                    >
                        <h2 className="text-base font-semibold text-ts-fg">Νέα συνομιλία με την πλατφόρμα</h2>
                        <label className="block text-sm text-ts-fg-soft">
                            Θέμα
                            <select
                                className="mt-1 w-full rounded-md border border-ts-border bg-ts-bg px-3 py-2 text-sm"
                                value={createForm.data.topic}
                                onChange={(event) => createForm.setData('topic', event.target.value)}
                            >
                                {topics.map((topic) => (
                                    <option key={topic.id} value={topic.id}>
                                        {topic.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="block text-sm text-ts-fg-soft">
                            Τίτλος
                            <input
                                className="mt-1 w-full rounded-md border border-ts-border bg-ts-bg px-3 py-2 text-sm"
                                value={createForm.data.subject}
                                onChange={(event) => createForm.setData('subject', event.target.value)}
                            />
                            {createForm.errors.subject && (
                                <span className="mt-1 block text-xs text-rose-600">
                                    {createForm.errors.subject}
                                </span>
                            )}
                        </label>
                        <label className="block text-sm text-ts-fg-soft">
                            Μήνυμα
                            <textarea
                                className="mt-1 min-h-32 w-full rounded-md border border-ts-border bg-ts-bg px-3 py-2 text-sm"
                                value={createForm.data.body}
                                onChange={(event) => createForm.setData('body', event.target.value)}
                            />
                            {createForm.errors.body && (
                                <span className="mt-1 block text-xs text-rose-600">
                                    {createForm.errors.body}
                                </span>
                            )}
                        </label>
                        <button
                            type="submit"
                            disabled={createForm.processing}
                            className="rounded-md bg-ts-accent px-3 py-1.5 text-sm text-ts-accent-fg disabled:opacity-60"
                        >
                            Έναρξη συνομιλίας
                        </button>
                    </form>
                ) : (
                    <div className="flex min-h-[40vh] items-center justify-center p-6 text-sm text-ts-muted">
                        Επιλέξτε συνομιλία για να απαντήσετε.
                    </div>
                )}
            </section>
        </div>
    );
}
