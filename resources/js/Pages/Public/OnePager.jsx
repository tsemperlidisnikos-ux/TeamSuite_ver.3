import { Head, Link } from '@inertiajs/react';

export default function OnePager({ screenshots = [], onePagerUrl }) {
    return (
        <div className="min-h-screen bg-slate-200 py-6 text-slate-900 print:bg-white print:py-0">
            <Head title="Φυλλάδιο" />

            <div className="mx-auto mb-4 flex max-w-[210mm] flex-wrap items-center justify-between gap-3 px-4 print:hidden">
                <Link href={route('home')} className="text-sm font-semibold text-teal-800 hover:underline">
                    Επιστροφή στην παρουσίαση
                </Link>
                <div className="flex gap-2">
                    <a
                        href={onePagerUrl}
                        className="rounded-md bg-teal-700 px-3 py-2 text-sm font-semibold text-white hover:bg-teal-600"
                    >
                        Λήψη PDF
                    </a>
                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="rounded-md border border-slate-400 bg-white px-3 py-2 text-sm font-semibold"
                    >
                        Εκτύπωση
                    </button>
                </div>
            </div>

            <article className="mx-auto min-h-[297mm] max-w-[210mm] bg-white px-8 py-8 shadow-xl print:min-h-0 print:shadow-none">
                <header className="flex items-start justify-between gap-4 border-b border-slate-200 pb-4">
                    <div>
                        <div className="flex items-center gap-3">
                            <img
                                src="/images/brand/apollon-patras-mark.png"
                                alt=""
                                className="h-12 w-12 object-contain"
                            />
                            <div className="text-3xl font-extrabold tracking-tight">TeamSuite</div>
                        </div>
                        <p className="mt-1 text-sm text-slate-600">
                            Διαχείριση αθλητικών συλλόγων και ακαδημιών
                        </p>
                    </div>
                    <div className="text-right text-sm text-slate-600">
                        <div>teamsuite.me</div>
                        <div>Δωρεάν δοκιμή κατόπιν αίτησης</div>
                    </div>
                </header>

                <h1 className="mt-6 text-2xl font-bold leading-tight">
                    Αθλητές, προπονήσεις, παρουσίες, συνδρομές και γονείς σε ένα σύστημα.
                </h1>
                <p className="mt-3 text-sm leading-relaxed text-slate-700">
                    Το TeamSuite είναι για τη γραμματεία του συλλόγου. Οι γονείς και οι προπονητές
                    βλέπουν από το κινητό ό,τι τους αφορά. Κάθε σύλλογος κρατά τα δικά του στοιχεία.
                </p>

                <div className="mt-6 grid gap-4 sm:grid-cols-2">
                    <section>
                        <h2 className="text-sm font-bold uppercase tracking-wide text-teal-800">Για τον σύλλογο</h2>
                        <ul className="mt-2 list-disc space-y-1 pl-5 text-sm text-slate-700">
                            <li>Μητρώο αθλητών, τμημάτων, προπονητών και γονέων</li>
                            <li>Πρόγραμμα, αγώνες και παρουσιολόγιο</li>
                            <li>Συνδρομές, εισπράξεις, έσοδα και έξοδα</li>
                            <li>Ανακοινώσεις και δημόσια εγγραφή αθλητή</li>
                        </ul>
                    </section>
                    <section>
                        <h2 className="text-sm font-bold uppercase tracking-wide text-teal-800">Για την οικογένεια</h2>
                        <ul className="mt-2 list-disc space-y-1 pl-5 text-sm text-slate-700">
                            <li>Πρόγραμμα των παιδιών</li>
                            <li>Οφειλές και πληρωμές</li>
                            <li>Ανακοινώσεις του συλλόγου</li>
                            <li>Πρόσβαση μόνο στα συνδεδεμένα παιδιά</li>
                        </ul>
                    </section>
                </div>

                {screenshots[0] ? (
                    <img
                        src={screenshots[0].src}
                        alt={screenshots[0].alt}
                        className="mt-6 w-full rounded-lg border border-slate-200"
                    />
                ) : null}

                <div className="mt-6 grid gap-3 sm:grid-cols-3">
                    {screenshots.slice(1, 4).map((shot) => (
                        <figure key={shot.src}>
                            <img src={shot.src} alt={shot.alt} className="w-full rounded-md border border-slate-200" />
                            <figcaption className="mt-1 text-xs font-semibold text-slate-700">{shot.title}</figcaption>
                        </figure>
                    ))}
                </div>

                <section className="mt-6 rounded-lg bg-slate-950 px-5 py-4 text-white">
                    <h2 className="text-base font-semibold">Πώς ξεκινάτε</h2>
                    <p className="mt-2 text-sm leading-relaxed text-white/85">
                        Συμπληρώστε την αίτηση στο teamsuite.me. Μετά την έγκριση ανοίγει ο λογαριασμός
                        του συλλόγου και μπορείτε να περάσετε αθλητές, τμήματα και χρήστες.
                    </p>
                </section>
            </article>
        </div>
    );
}
