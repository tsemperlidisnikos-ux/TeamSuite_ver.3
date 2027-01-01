import { usePage } from '@inertiajs/react';

export default function ClubUsageExpiryNotice({ padded = false }) {
    const { clubUsageAlert } = usePage().props;

    if (!clubUsageAlert?.message) {
        return null;
    }

    return (
        <div
            className={`border-b border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-950 ${
                padded ? 'lg:px-8' : ''
            }`}
        >
            {clubUsageAlert.message}
        </div>
    );
}
