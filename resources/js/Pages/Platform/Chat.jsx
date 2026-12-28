import SupportChatPanel from '@/Components/SupportChatPanel';
import PlatformLayout from '@/Layouts/PlatformLayout';
import { Head } from '@inertiajs/react';

export default function Chat({ threads = [], thread = null }) {
    return (
        <PlatformLayout title="Συνομιλίες συλλόγων" activeNav="chat" wide>
            <Head title="Συνομιλίες συλλόγων" />
            <p className="mb-4 text-sm text-ts-muted">
                Συνομιλίες με τον διαχειριστή και τη γραμματεία κάθε συλλόγου.
            </p>
            <SupportChatPanel
                threads={threads}
                thread={thread}
                showClub
                listHref={route('platform.chat.index')}
                threadHref={(id) => route('platform.chat.show', id)}
                replyRoute={(id) => route('platform.chat.reply', id)}
                closeRoute={(id) => route('platform.chat.close', id)}
                deleteRoute={(id) => route('platform.chat.destroy', id)}
                emptyLabel="Κανένας σύλλογος δεν έχει ανοίξει συνομιλία."
            />
        </PlatformLayout>
    );
}
