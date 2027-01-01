import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';

export default function ClubUsageReadOnlyNotice({ padded = false }) {
    const { clubUsageReadOnly } = usePage().props;
    const active = Boolean(clubUsageReadOnly?.message);

    useEffect(() => {
        document.body.classList.toggle('usage-readonly', active);

        if (!active) {
            return undefined;
        }

        const originalPrint = window.print.bind(window);
        window.print = () => {};

        return () => {
            document.body.classList.remove('usage-readonly');
            window.print = originalPrint;
        };
    }, [active]);

    if (!active) {
        return null;
    }

    return (
        <div
            className={`border-b border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-950 ${
                padded ? 'lg:px-8' : ''
            }`}
        >
            {clubUsageReadOnly.message}
        </div>
    );
}
