export function recordActivityView(page, label) {
    if (!page || !label || typeof window === 'undefined' || !window.axios) {
        return;
    }

    window.axios.post(route('activity.client'), { page, label }).catch(() => {});
}
