export default function ActivityLogPager({ pagination, onPage }) {
    const page = pagination?.page || 1;
    const lastPage = pagination?.last_page || 1;
    const total = pagination?.total || 0;

    if (total === 0) {
        return null;
    }

    return (
        <div className="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-ts-muted">
            <span>
                Σελίδα {page} / {lastPage} · {total} κινήσεις
            </span>
            <div className="flex gap-2">
                <button
                    type="button"
                    className="rounded-md border border-ts-border px-3 py-1.5 text-sm text-ts-fg disabled:opacity-40"
                    disabled={page <= 1}
                    onClick={() => onPage(page - 1)}
                >
                    Προηγούμενη
                </button>
                <button
                    type="button"
                    className="rounded-md border border-ts-border px-3 py-1.5 text-sm text-ts-fg disabled:opacity-40"
                    disabled={page >= lastPage}
                    onClick={() => onPage(page + 1)}
                >
                    Επόμενη
                </button>
            </div>
        </div>
    );
}
