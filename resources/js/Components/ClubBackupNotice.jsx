import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

const DEFAULT_MESSAGE =
    'Γίνεται backup. Μην κάνετε καμία καταχώρηση ή κίνηση μέχρι να ολοκληρωθεί.';

export default function ClubBackupNotice({ padded = false }) {
    const { auth, currentClub, clubBackupNotice } = usePage().props;
    const [notice, setNotice] = useState(clubBackupNotice);
    const clubId = currentClub?.id || auth?.user?.active_club_id || null;
    const canPoll = Boolean(auth?.user && clubId);

    useEffect(() => {
        setNotice(clubBackupNotice);
    }, [clubBackupNotice?.active, clubBackupNotice?.message]);

    useEffect(() => {
        if (!canPoll) {
            return undefined;
        }

        let cancelled = false;

        const tick = async () => {
            try {
                const response = await fetch(route('club-backup.status'), {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });

                if (!response.ok || cancelled) {
                    return;
                }

                const data = await response.json();
                if (!cancelled) {
                    setNotice(data);
                }
            } catch {
                // Keep the last known notice if the status check fails.
            }
        };

        tick();
        const intervalId = window.setInterval(tick, 4000);

        return () => {
            cancelled = true;
            window.clearInterval(intervalId);
        };
    }, [canPoll, clubId]);

    if (!notice?.active) {
        return null;
    }

    return (
        <div
            role="status"
            aria-live="polite"
            className={`border-b border-amber-300 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-950 ${
                padded ? 'lg:px-8' : ''
            }`}
        >
            {notice.message || DEFAULT_MESSAGE}
        </div>
    );
}
