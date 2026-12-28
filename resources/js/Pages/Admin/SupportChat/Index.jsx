import SupportChatPanel from '@/Components/SupportChatPanel';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head } from '@inertiajs/react';

export default function SupportChatIndex({ topics = [], threads = [], thread = null }) {
    return (
        <AdminLayout title="Συνομιλία με την πλατφόρμα">
            <Head title="Συνομιλία με την πλατφόρμα" />
            <p className="mb-4 text-sm text-ts-muted">
                Ο διαχειριστής και η γραμματεία μπορούν να μιλήσουν με τον διαχειριστή πλατφόρμας για
                θέματα του συλλόγου.
            </p>
            <SupportChatPanel
                topics={topics}
                threads={threads}
                thread={thread}
                listHref={route('admin.support-chat.index')}
                threadHref={(id) => route('admin.support-chat.show', id)}
                createRoute={route('admin.support-chat.store')}
                replyRoute={(id) => route('admin.support-chat.reply', id)}
                closeRoute={(id) => route('admin.support-chat.close', id)}
            />
        </AdminLayout>
    );
}
