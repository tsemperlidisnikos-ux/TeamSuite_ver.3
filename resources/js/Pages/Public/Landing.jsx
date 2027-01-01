import { Head, Link } from '@inertiajs/react';

const FEATURES = [
    {
        title: 'Μητρώο αθλητών',
        body: 'Καρτέλες, τμήματα, γονείς, ιατρικά στοιχεία και ιστορικό σε ένα σημείο.',
    },
    {
        title: 'Πρόγραμμα και παρουσίες',
        body: 'Προπονήσεις, αγώνες, ημερολόγιο και παρουσιολόγιο ανά τμήμα.',
    },
    {
        title: 'Συνδρομές και ταμείο',
        body: 'Οφειλές, εισπράξεις, έσοδα, έξοδα και εικόνα του μήνα.',
    },
    {
        title: 'Γονείς και προπονητές',
        body: 'Ξεχωριστή πρόσβαση από κινητό για πρόγραμμα, πληρωμές και ανακοινώσεις.',
    },
    {
        title: 'Επικοινωνία',
        body: 'Ανακοινώσεις προς γονείς και αθλητές, με ειδοποιήσεις από τον σύλλογο.',
    },
    {
        title: 'Κάθε σύλλογος χωριστά',
        body: 'Οι καταχωρήσεις μένουν στον σύλλογο. Τις βλέπουν μόνο οι δικοί του χρήστες.',
    },
];

const STEPS = [
    { n: '1', title: 'Αίτηση', body: 'Ο σύλλογος συμπληρώνει τη φόρμα δοκιμής.' },
    { n: '2', title: 'Έγκριση', body: 'Ελέγχουμε τα στοιχεία και ανοίγουμε λογαριασμό.' },
    { n: '3', title: 'Χρήση', body: 'Γραμματεία, προπονητές και γονείς μπαίνουν με τον ρόλο τους.' },
];

export default function Landing({ screenshots = [], videoUrl, onePagerUrl }) {
    return (
        <div className="min-h-screen bg-ts-bg text-ts-fg">
            <Head title="Διαχείριση αθλητικών ακαδημιών">
                <meta
                    head-key="description"
                    name="description"
                    content="Το TeamSuite οργανώνει αθλητές, προπονήσεις, παρουσίες, συνδρομές και επικοινωνία για αθλητικούς συλλόγους και ακαδημίες."
                />
            </Head>

            <header className="sticky top-0 z-20 border-b border-white/10 bg-black text-white">
                <div className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
                    <Link href={route('home')} className="flex items-center gap-2 text-lg font-extrabold tracking-tight">
                        <img
                            src="/images/brand/apollon-patras-mark.png"
                            alt=""
                            className="h-8 w-8 object-contain"
                        />
                        TeamSuite
                    </Link>
                    <nav className="flex items-center gap-2 sm:gap-3">
                        <a href="#screens" className="hidden text-sm text-white/80 hover:text-white sm:inline">
                            Οθόνες
                        </a>
                        <a href="#video" className="hidden text-sm text-white/80 hover:text-white sm:inline">
                            Βίντεο
                        </a>
                        <Link
                            href={route('login')}
                            className="rounded-md px-3 py-2 text-sm text-white/90 hover:bg-white/10"
                        >
                            Σύνδεση
                        </Link>
                        <Link
                            href={route('register')}
                            className="rounded-md bg-teal-500 px-3 py-2 text-sm font-semibold text-white hover:bg-teal-400"
                        >
                            Ζήτα δοκιμή
                        </Link>
                    </nav>
                </div>
            </header>

            <section className="relative overflow-hidden bg-black text-white">
                <div
                    className="pointer-events-none absolute -left-16 top-0 h-80 w-80 rounded-full bg-teal-500/25 blur-3xl"
                    aria-hidden
                />
                <div className="relative mx-auto grid max-w-6xl gap-10 px-4 py-16 sm:px-6 lg:grid-cols-[1.1fr_0.9fr] lg:items-center lg:py-24">
                    <div>
                        <p className="text-sm font-semibold uppercase tracking-[0.2em] text-teal-300">
                            Για αθλητικούς συλλόγους και ακαδημίες
                        </p>
                        <h1 className="mt-4 text-4xl font-extrabold leading-tight tracking-tight sm:text-5xl">
                            Όλη η ακαδημία σε μία εφαρμογή
                        </h1>
                        <p className="mt-5 max-w-xl text-base leading-relaxed text-white/80 sm:text-lg">
                            Αθλητές, προπονήσεις, παρουσίες, συνδρομές και γονείς. Η γραμματεία δουλεύει
                            από τον υπολογιστή. Γονείς και προπονητές ανοίγουν την εφαρμογή από το κινητό.
                        </p>
                        <div className="mt-8 flex flex-wrap gap-3">
                            <Link
                                href={route('register')}
                                className="rounded-md bg-teal-500 px-5 py-3 text-sm font-semibold text-white hover:bg-teal-400"
                            >
                                Ζήτα δωρεάν δοκιμή
                            </Link>
                            <a
                                href="#video"
                                className="rounded-md border border-white/20 px-5 py-3 text-sm font-semibold text-white hover:bg-white/10"
                            >
                                Δες το βίντεο
                            </a>
                        </div>
                    </div>
                    {screenshots[0] ? (
                        <img
                            src={screenshots[0].src}
                            alt={screenshots[0].alt}
                            className="w-full rounded-2xl border border-white/10 shadow-[0_24px_60px_rgba(0,0,0,0.45)]"
                        />
                    ) : null}
                </div>
            </section>

            <section className="mx-auto max-w-6xl px-4 py-16 sm:px-6">
                <h2 className="text-2xl font-bold tracking-tight sm:text-3xl">Τι καλύπτει ο σύλλογος</h2>
                <p className="mt-3 max-w-2xl text-ts-muted">
                    Η καθημερινή δουλειά της γραμματείας, των προπονητών και των γονέων μένει στο ίδιο σύστημα.
                </p>
                <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {FEATURES.map((feature) => (
                        <article
                            key={feature.title}
                            className="rounded-2xl border border-ts-border bg-ts-surface p-5 shadow-sm"
                        >
                            <h3 className="text-base font-semibold">{feature.title}</h3>
                            <p className="mt-2 text-sm leading-relaxed text-ts-muted">{feature.body}</p>
                        </article>
                    ))}
                </div>
            </section>

            <section id="screens" className="bg-ts-surface py-16">
                <div className="mx-auto max-w-6xl px-4 sm:px-6">
                    <h2 className="text-2xl font-bold tracking-tight sm:text-3xl">Πώς φαίνεται μέσα</h2>
                    <p className="mt-3 max-w-2xl text-ts-muted">
                        Πραγματικές οθόνες από περιβάλλον επίδειξης, με στοιχεία δοκιμής.
                    </p>
                    <div className="mt-8 grid gap-6 lg:grid-cols-2">
                        {screenshots.map((shot) => (
                            <figure
                                key={shot.src}
                                className="overflow-hidden rounded-2xl border border-ts-border bg-ts-bg"
                            >
                                <img src={shot.src} alt={shot.alt} className="w-full" />
                                <figcaption className="px-4 py-3">
                                    <div className="text-sm font-semibold">{shot.title}</div>
                                    <div className="mt-1 text-sm text-ts-muted">{shot.caption}</div>
                                </figcaption>
                            </figure>
                        ))}
                    </div>
                </div>
            </section>

            <section id="video" className="mx-auto max-w-6xl px-4 py-16 sm:px-6">
                <h2 className="text-2xl font-bold tracking-tight sm:text-3xl">Σύντομη παρουσίαση</h2>
                <p className="mt-3 max-w-2xl text-ts-muted">
                    Ένα λεπτό για να δεις το TeamSuite, το λογότυπο και τις βασικές οθόνες.
                </p>
                <div className="mt-8 overflow-hidden rounded-2xl border border-ts-border bg-black">
                    <video
                        className="aspect-video w-full"
                        controls
                        preload="metadata"
                        poster={screenshots[0]?.src}
                    >
                        <source src={videoUrl} type="video/mp4" />
                    </video>
                </div>
                <div className="mt-4">
                    <a
                        href={onePagerUrl}
                        className="text-sm font-semibold text-ts-accent hover:underline"
                    >
                        Κατέβασε το φυλλάδιο μίας σελίδας
                    </a>
                    <span className="mx-2 text-ts-muted">·</span>
                    <Link href={route('public.one-pager')} className="text-sm font-semibold text-ts-accent hover:underline">
                        Δες το φυλλάδιο στην οθόνη
                    </Link>
                </div>
            </section>

            <section className="bg-black py-16 text-white">
                <div className="mx-auto max-w-6xl px-4 sm:px-6">
                    <h2 className="text-2xl font-bold tracking-tight sm:text-3xl">Πώς ξεκινά ο σύλλογος</h2>
                    <div className="mt-8 grid gap-4 md:grid-cols-3">
                        {STEPS.map((step) => (
                            <article key={step.n} className="rounded-2xl border border-white/10 bg-white/5 p-5">
                                <div className="text-sm font-semibold text-teal-300">Βήμα {step.n}</div>
                                <h3 className="mt-2 text-lg font-semibold">{step.title}</h3>
                                <p className="mt-2 text-sm leading-relaxed text-white/75">{step.body}</p>
                            </article>
                        ))}
                    </div>
                    <div className="mt-10 flex flex-wrap gap-3">
                        <Link
                            href={route('register')}
                            className="rounded-md bg-teal-500 px-5 py-3 text-sm font-semibold text-white hover:bg-teal-400"
                        >
                            Ζήτα δωρεάν δοκιμή
                        </Link>
                        <Link
                            href={route('login')}
                            className="rounded-md border border-white/20 px-5 py-3 text-sm font-semibold text-white hover:bg-white/10"
                        >
                            Έχω ήδη λογαριασμό
                        </Link>
                    </div>
                </div>
            </section>

            <footer className="border-t border-ts-border bg-ts-surface">
                <div className="mx-auto flex max-w-6xl flex-col gap-3 px-4 py-6 text-sm text-ts-muted sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <div>TeamSuite · teamsuite.me</div>
                    <div className="flex flex-wrap gap-4">
                        <Link href={route('public.legal.show', 'terms')} className="hover:text-ts-fg">
                            Όροι χρήσης
                        </Link>
                        <Link href={route('public.legal.show', 'privacy')} className="hover:text-ts-fg">
                            Απόρρητο
                        </Link>
                        <Link href={route('login')} className="hover:text-ts-fg">
                            Σύνδεση
                        </Link>
                    </div>
                </div>
            </footer>
        </div>
    );
}
