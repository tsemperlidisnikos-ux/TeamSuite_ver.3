import { Link, usePage } from '@inertiajs/react';

function platformHref(name, fallback) {
    try {
        return route(name);
    } catch {
        return fallback;
    }
}

export default function PlatformLayout({
    title = 'Διαχείριση',
    children,
    activeNav = 'manage',
    wide = false,
}) {
    const { auth, flash, platformChatUnread, platformBackupAlert, platformUsageExpiryAlert } = usePage().props;
    const chatUnread = Number(platformChatUnread || 0);
    const shell = wide ? 'mx-auto w-full max-w-[1600px] px-3 py-4 lg:px-6' : 'mx-auto max-w-7xl px-4 py-6 lg:px-8';
    const nav = [
        { id: 'manage', label: 'Διαχείριση', href: platformHref('platform.dashboard', '/platform') },
        { id: 'users', label: 'Χρήστες', href: platformHref('platform.users.index', '/platform/users') },
        { id: 'club-users', label: 'Χρήστες συλλόγου', href: platformHref('platform.club-users.index', '/platform/club-users') },
        { id: 'packages', label: 'Πακέτα αδειών', href: platformHref('platform.license-packages.index', '/platform/license-packages') },
        { id: 'waitlist', label: 'Λίστα αναμονής', href: platformHref('platform.waitlist.index', '/platform/waitlist') },
        { id: 'chat', label: 'Συνομιλίες', href: platformHref('platform.chat.index', '/platform/chat') },
        { id: 'logins', label: 'Ιστορικό εισόδων', href: platformHref('platform.logins.index', '/platform/logins') },
        { id: 'clubs', label: 'Σύλλογοι', href: platformHref('platform.clubs.index', '/platform/clubs') },
        { id: 'activity', label: 'Ημερολόγιο συλλόγου', href: platformHref('platform.activity.index', '/platform/activity') },
    ];

    return (
        <div className="min-h-screen bg-ts-bg text-ts-fg">
            <header className="border-b border-ts-border/80 bg-ts-bg">
                <div className={`flex flex-wrap items-start justify-between gap-3 ${shell}`}>
                    <div>
                        <div className="text-[11px] uppercase tracking-[0.16em] text-ts-accent">
                            Platform Admin
                        </div>
                        <h1 className="text-2xl font-semibold text-ts-fg">{title}</h1>
                        <p className="mt-1 max-w-xl text-sm text-ts-muted">
                            Ρυθμίσεις πλατφόρμας και ακαδημίας για συλλόγους και καταλόγους.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <span className="me-2 text-ts-muted">{auth?.user?.name}</span>
                        {nav.map((item) => (
                            <Link
                                key={item.id}
                                href={item.href}
                                className={`rounded-md px-2.5 py-1.5 ${
                                    activeNav === item.id
                                        ? 'bg-ts-accent text-ts-accent-fg'
                                        : 'text-ts-fg-soft hover:bg-ts-surface hover:text-ts-fg'
                                }`}
                            >
                                {item.label}
                                {item.id === 'chat' && chatUnread > 0 ? ` (${chatUnread > 99 ? '99+' : chatUnread})` : ''}
                            </Link>
                        ))}
                        <Link
                            href={route('logout')}
                            method="post"
                            as="button"
                            className="rounded-md px-2.5 py-1.5 text-rose-600 hover:bg-rose-50"
                        >
                            Αποσύνδεση
                        </Link>
                    </div>
                </div>
            </header>

            <main className={shell}>
                {flash?.success && (
                    <div className="mb-4 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">
                        {flash.success}
                    </div>
                )}
                {flash?.error && (
                    <div className="mb-4 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800">
                        {flash.error}
                    </div>
                )}
                {platformBackupAlert?.message ? (
                    <div className="mb-4 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800">
                        {platformBackupAlert.message}{' '}
                        {platformBackupAlert.href ? (
                            <Link href={platformBackupAlert.href} className="font-medium underline">
                                Άνοιγμα
                            </Link>
                        ) : null}
                    </div>
                ) : null}
                {platformUsageExpiryAlert?.message ? (
                    <div className="mb-4 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-950">
                        {platformUsageExpiryAlert.message}{' '}
                        {platformUsageExpiryAlert.href ? (
                            <Link href={platformUsageExpiryAlert.href} className="font-medium underline">
                                Άνοιγμα
                            </Link>
                        ) : null}
                    </div>
                ) : null}
                {children}
            </main>
        </div>
    );
}
