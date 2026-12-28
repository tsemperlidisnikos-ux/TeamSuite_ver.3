<?php

namespace App\Services\Audit;

use Illuminate\Support\Str;

class ClubActivityPageCatalog
{
    /**
     * @var array<string, string>
     */
    private const PAGES = [
        'dashboard' => 'την επισκόπηση',
        'admin.athletes.index' => 'τη λίστα αθλητών',
        'admin.athletes.show' => 'την καρτέλα αθλητή',
        'admin.athlete-documents.index' => 'τη λίστα εγγράφων αθλητών',
        'admin.attendance.index' => 'τις παρουσίες',
        'admin.transactions.index' => 'τις συναλλαγές',
        'admin.classes.index' => 'τη λίστα τμημάτων',
        'admin.classes.show' => 'την καρτέλα τμήματος',
        'admin.fees.index' => 'τις συνδρομές',
        'admin.announcements.index' => 'τις ανακοινώσεις',
        'admin.coaches.index' => 'τους προπονητές',
        'admin.staff.index' => 'το προσωπικό',
        'admin.members.index' => 'τα μέλη',
        'admin.trainings.index' => 'τις προπονήσεις',
        'admin.matches.index' => 'τους αγώνες',
        'admin.schedule.index' => 'το πρόγραμμα',
        'admin.warehouse.index' => 'την αποθήκη',
        'admin.rentals.index' => 'τις ενοικιάσεις',
        'admin.photos.index' => 'τις φωτογραφίες',
        'admin.partners.index' => 'τις συμβεβλημένες επιχειρήσεις',
        'admin.protocol.index' => 'το πρωτόκολλο εγγράφων',
        'admin.parents.index' => 'τους γονείς',
        'admin.calendar.index' => 'το ημερολόγιο',
        'admin.finance.index' => 'τα οικονομικά',
        'admin.prints.index' => 'τις εκτυπώσεις',
        'admin.setup.wizard' => 'τον οδηγό αρχικής ρύθμισης',
        'admin.settings.index' => 'τις ρυθμίσεις',
        'admin.settings.seasons.rollover' => 'την αλλαγή σεζόν',
        'admin.receipts.index' => 'τις αποδείξεις',
        'admin.settings.backup.index' => 'τα αντίγραφα ασφαλείας',
        'profile.edit' => 'το προφίλ',
        'portal.parent' => 'την πύλη γονέα',
        'portal.coach' => 'την πύλη προπονητή',
        'portal.athlete' => 'την πύλη αθλητή',
        'athlete-documents.file' => 'ένα αρχείο εγγράφου αθλητή',
        'platform.dashboard' => 'την πλατφόρμα',
        'platform.users.index' => 'τους χρήστες πλατφόρμας',
        'platform.club-users.index' => 'τους χρήστες συλλόγων',
        'platform.clubs.index' => 'τους συλλόγους',
        'platform.waitlist.index' => 'τη λίστα αναμονής',
        'platform.chat.index' => 'τις συνομιλίες συλλόγων',
        'admin.support-chat.index' => 'τη συνομιλία με την πλατφόρμα',
        'platform.logins.index' => 'το ιστορικό συνδέσεων',
        'platform.license-packages.index' => 'τα πακέτα άδειας',
        'platform.backup.diagnostics' => 'τα διαγνωστικά αντιγράφων',
    ];

    /**
     * @var array<string, string>
     */
    private const ACTIONS = [
        'admin.announcements.store' => 'Δημιούργησε ανακοίνωση',
        'admin.announcements.update' => 'Ενημέρωσε ανακοίνωση',
        'admin.announcements.destroy' => 'Διέγραψε ανακοίνωση',
        'admin.announcements.resend-failed' => 'Ξανάστειλε αποτυχημένη ανακοίνωση',
        'admin.associations.store' => 'Πρόσθεσε σωματείο',
        'admin.associations.update' => 'Ενημέρωσε σωματείο',
        'admin.associations.destroy' => 'Διέγραψε σωματείο',
        'admin.athlete-documents.review' => 'Έλεγξε έγγραφο αθλητή',
        'admin.athletes.store' => 'Δημιούργησε αθλητή',
        'admin.athletes.update' => 'Ενημέρωσε αθλητή',
        'admin.athletes.destroy' => 'Διέγραψε αθλητή',
        'admin.athletes.bulk' => 'Έκανε μαζική ενημέρωση αθλητών',
        'admin.athletes.import' => 'Εισήγαγε αθλητές',
        'admin.athletes.health-reminders' => 'Έστειλε υπενθυμίσεις καρτών υγείας',
        'admin.athletes.applications.update' => 'Ενημέρωσε αίτηση εγγραφής',
        'admin.athletes.applications.approve' => 'Ενέκρινε αίτηση εγγραφής',
        'admin.athletes.applications.reject' => 'Απέρριψε αίτηση εγγραφής',
        'admin.athletes.progress.store' => 'Κατέγραψε πρόοδο αθλητή',
        'admin.athletes.progress.destroy' => 'Διέγραψε πρόοδο αθλητή',
        'admin.athletes.tab-view' => 'Άνοιξε ενότητα καρτέλας αθλητή',
        'admin.attendance.upsert' => 'Κατέγραψε παρουσία',
        'admin.attendance.mark-all' => 'Σημείωσε παρουσίες μαζικά',
        'admin.classes.store' => 'Δημιούργησε τμήμα',
        'admin.classes.update' => 'Ενημέρωσε τμήμα',
        'admin.classes.destroy' => 'Διέγραψε τμήμα',
        'admin.classes.athletes.attach' => 'Πρόσθεσε αθλητή σε τμήμα',
        'admin.classes.athletes.detach' => 'Αφαίρεσε αθλητή από τμήμα',
        'admin.coaches.store' => 'Πρόσθεσε προπονητή',
        'admin.coaches.bulk' => 'Έκανε μαζική ενημέρωση προπονητών',
        'admin.coaches.update' => 'Ενημέρωσε προπονητή',
        'admin.coaches.destroy' => 'Διέγραψε προπονητή',
        'admin.fees.bulk-charge' => 'Χρέωσε συνδρομές μαζικά',
        'admin.fees.generate-from-templates' => 'Δημιούργησε χρεώσεις από πρότυπα',
        'admin.fees.remind-debts' => 'Έστειλε υπενθυμίσεις οφειλών',
        'admin.fees.templates.store' => 'Πρόσθεσε πρότυπο χρέωσης',
        'admin.fees.templates.fix-inactive' => 'Διόρθωσε ανενεργά πρότυπα χρέωσης',
        'admin.fees.templates.update' => 'Ενημέρωσε πρότυπο χρέωσης',
        'admin.fees.templates.destroy' => 'Διέγραψε πρότυπο χρέωσης',
        'admin.fees.viva' => 'Ξεκίνησε πληρωμή συνδρομής',
        'admin.finance.accounts.store' => 'Πρόσθεσε ταμείο',
        'admin.finance.accounts.destroy' => 'Διέγραψε ταμείο',
        'admin.finance.budget.store' => 'Πρόσθεσε γραμμή προϋπολογισμού',
        'admin.finance.budget.update' => 'Ενημέρωσε γραμμή προϋπολογισμού',
        'admin.finance.budget.destroy' => 'Διέγραψε γραμμή προϋπολογισμού',
        'admin.finance.close-month' => 'Έκλεισε οικονομικό μήνα',
        'admin.finance.reopen-month' => 'Άνοιξε ξανά οικονομικό μήνα',
        'admin.finance.expenses.store' => 'Καταχώρισε έξοδο',
        'admin.finance.expenses.update' => 'Ενημέρωσε έξοδο',
        'admin.finance.expenses.destroy' => 'Διέγραψε έξοδο',
        'admin.finance.revenues.store' => 'Καταχώρισε έσοδο',
        'admin.finance.revenues.update' => 'Ενημέρωσε έσοδο',
        'admin.finance.revenues.destroy' => 'Διέγραψε έσοδο',
        'admin.matches.store' => 'Πρόσθεσε αγώνα',
        'admin.matches.update' => 'Ενημέρωσε αγώνα',
        'admin.matches.destroy' => 'Διέγραψε αγώνα',
        'admin.members.store' => 'Πρόσθεσε μέλος',
        'admin.members.update' => 'Ενημέρωσε μέλος',
        'admin.members.destroy' => 'Διέγραψε μέλος',
        'admin.parents.store' => 'Πρόσθεσε γονέα',
        'admin.parents.update' => 'Ενημέρωσε γονέα',
        'admin.parents.destroy' => 'Διέγραψε γονέα',
        'admin.partners.store' => 'Πρόσθεσε συμβεβλημένη επιχείρηση',
        'admin.partners.update' => 'Ενημέρωσε συμβεβλημένη επιχείρηση',
        'admin.partners.destroy' => 'Διέγραψε συμβεβλημένη επιχείρηση',
        'admin.partners.favorite' => 'Άλλαξε αγαπημένη συμβεβλημένη επιχείρηση',
        'admin.partners.offers.store' => 'Πρόσθεσε προσφορά συνεργάτη',
        'admin.photos.store' => 'Ανέβασε φωτογραφία',
        'admin.photos.update' => 'Ενημέρωσε φωτογραφία',
        'admin.photos.destroy' => 'Διέγραψε φωτογραφία',
        'admin.prints.applications.destroy' => 'Διέγραψε αίτηση από τις εκτυπώσεις',
        'admin.prints.applications.destroy-all' => 'Διέγραψε όλες τις αιτήσεις από τις εκτυπώσεις',
        'admin.protocol.store' => 'Καταχώρισε έγγραφο πρωτοκόλλου',
        'admin.protocol.update' => 'Ενημέρωσε έγγραφο πρωτοκόλλου',
        'admin.protocol.destroy' => 'Διέγραψε έγγραφο πρωτοκόλλου',
        'admin.receipts.cancel' => 'Ακύρωσε απόδειξη',
        'admin.rentals.store' => 'Πρόσθεσε ενοικίαση',
        'admin.rentals.save-availability' => 'Αποθήκευσε διαθεσιμότητα ενοικιάσεων',
        'admin.rentals.book' => 'Δημιούργησε κράτηση ενοικίασης',
        'admin.rentals.upload-media' => 'Ανέβασε αρχείο ενοικίασης',
        'admin.rentals.update' => 'Ενημέρωσε ενοικίαση',
        'admin.rentals.destroy' => 'Διέγραψε ενοικίαση',
        'admin.rentals.booking.update' => 'Ενημέρωσε κράτηση ενοικίασης',
        'admin.rentals.cancel' => 'Ακύρωσε κράτηση ενοικίασης',
        'admin.rentals.collect' => 'Εισέπραξε κράτηση ενοικίασης',
        'admin.schedule.store' => 'Πρόσθεσε ώρα προγράμματος',
        'admin.schedule.generate-trainings' => 'Δημιούργησε προπονήσεις από το πρόγραμμα',
        'admin.schedule.update' => 'Ενημέρωσε ώρα προγράμματος',
        'admin.schedule.destroy' => 'Διέγραψε ώρα προγράμματος',
        'admin.settings.associations.store' => 'Πρόσθεσε ομάδα σωματείου',
        'admin.settings.associations.update' => 'Ενημέρωσε ομάδα σωματείου',
        'admin.settings.associations.destroy' => 'Διέγραψε ομάδα σωματείου',
        'admin.settings.backup.confirm' => 'Επιβεβαίωσε επαναφορά αντιγράφου',
        'admin.settings.backup.preview' => 'Προεπισκόπησε αντίγραφο ασφαλείας',
        'admin.settings.backup.restore' => 'Επανέφερε αντίγραφο ασφαλείας',
        'admin.settings.backup.schedule' => 'Αποθήκευσε πρόγραμμα αντιγράφων',
        'admin.settings.clothing.store' => 'Πρόσθεσε πακέτο ρουχισμού',
        'admin.settings.clothing.destroy' => 'Διέγραψε πακέτο ρουχισμού',
        'admin.settings.club.update' => 'Αποθήκευσε στοιχεία συλλόγου',
        'admin.settings.discounts.store' => 'Πρόσθεσε λόγο έκπτωσης',
        'admin.settings.discounts.destroy' => 'Διέγραψε λόγο έκπτωσης',
        'admin.settings.email.update' => 'Αποθήκευσε ρυθμίσεις email',
        'admin.settings.email.test' => 'Έστειλε δοκιμαστικό email',
        'admin.settings.facilities.store' => 'Πρόσθεσε γήπεδο',
        'admin.settings.facilities.update' => 'Ενημέρωσε γήπεδο',
        'admin.settings.facilities.destroy' => 'Διέγραψε γήπεδο',
        'admin.settings.gdpr.update' => 'Αποθήκευσε ρυθμίσεις GDPR',
        'admin.settings.gdpr.amka-logs' => 'Διέγραψε ιστορικό πρόσβασης ΑΜΚΑ',
        'admin.settings.gdpr.consent' => 'Κατέγραψε συναίνεση GDPR',
        'admin.settings.gdpr.dpa' => 'Αποθήκευσε σύμβαση επεξεργασίας GDPR',
        'admin.settings.gdpr.erase' => 'Διέγραψε προσωπικά στοιχεία GDPR',
        'admin.settings.gdpr.retention' => 'Αποθήκευσε πολιτική διατήρησης',
        'admin.settings.gdpr.retention-apply' => 'Εφάρμοσε διατήρηση δεδομένων',
        'admin.settings.gdpr.retention-full' => 'Εφάρμοσε πλήρη διατήρηση δεδομένων',
        'admin.settings.gdpr.retention-months' => 'Αποθήκευσε μήνες διατήρησης',
        'admin.settings.payments.update' => 'Αποθήκευσε ρυθμίσεις πληρωμών',
        'admin.settings.public.update' => 'Αποθήκευσε δημόσια εγγραφή',
        'admin.settings.receipts.store' => 'Πρόσθεσε σειρά αποδείξεων',
        'admin.settings.receipts.destroy' => 'Διέγραψε σειρά αποδείξεων',
        'admin.settings.seasons.store' => 'Πρόσθεσε σεζόν',
        'admin.settings.seasons.rollover.store' => 'Ολοκλήρωσε αλλαγή σεζόν',
        'admin.settings.seasons.update' => 'Ενημέρωσε σεζόν',
        'admin.settings.seasons.destroy' => 'Διέγραψε σεζόν',
        'admin.settings.sizes.update' => 'Αποθήκευσε μεγεθολόγιο',
        'admin.settings.sms.update' => 'Αποθήκευσε ρυθμίσεις SMS',
        'admin.settings.sms.test' => 'Έστειλε δοκιμαστικό SMS',
        'admin.settings.sports.store' => 'Πρόσθεσε άθλημα',
        'admin.settings.sports.catalog' => 'Ενημέρωσε κατάλογο αθλημάτων',
        'admin.settings.sports.update' => 'Ενημέρωσε άθλημα',
        'admin.settings.sports.destroy' => 'Διέγραψε άθλημα',
        'admin.settings.terms.update' => 'Αποθήκευσε όρους',
        'admin.settings.users.store' => 'Πρόσθεσε χρήστη συλλόγου',
        'admin.settings.users.update' => 'Ενημέρωσε χρήστη συλλόγου',
        'admin.settings.users.destroy' => 'Διέγραψε χρήστη συλλόγου',
        'admin.setup.wizard.update' => 'Αποθήκευσε βήμα αρχικής ρύθμισης',
        'admin.sports.store' => 'Πρόσθεσε άθλημα',
        'admin.sports.update' => 'Ενημέρωσε άθλημα',
        'admin.sports.destroy' => 'Διέγραψε άθλημα',
        'admin.staff.store' => 'Πρόσθεσε μέλος προσωπικού',
        'admin.staff.bulk' => 'Έκανε μαζική ενημέρωση προσωπικού',
        'admin.staff.update' => 'Ενημέρωσε μέλος προσωπικού',
        'admin.staff.destroy' => 'Διέγραψε μέλος προσωπικού',
        'admin.trainings.store' => 'Πρόσθεσε προπόνηση',
        'admin.trainings.bulk' => 'Έκανε μαζική ενημέρωση προπονήσεων',
        'admin.trainings.bulk-delete' => 'Διέγραψε προπονήσεις μαζικά',
        'admin.trainings.recurring' => 'Δημιούργησε επαναλαμβανόμενες προπονήσεις',
        'admin.trainings.remind-tomorrow' => 'Έστειλε υπενθύμιση αυριανών προπονήσεων',
        'admin.trainings.update' => 'Ενημέρωσε προπόνηση',
        'admin.trainings.destroy' => 'Διέγραψε προπόνηση',
        'admin.transactions.store' => 'Καταχώρισε συναλλαγή',
        'admin.transactions.update' => 'Ενημέρωσε συναλλαγή',
        'admin.transactions.destroy' => 'Διέγραψε συναλλαγή',
        'admin.warehouse.store' => 'Πρόσθεσε προϊόν αποθήκης',
        'admin.warehouse.import' => 'Εισήγαγε προϊόντα αποθήκης',
        'admin.warehouse.movements.store' => 'Κατέγραψε κίνηση αποθήκης',
        'admin.warehouse.update' => 'Ενημέρωσε προϊόν αποθήκης',
        'admin.warehouse.destroy' => 'Διέγραψε προϊόν αποθήκης',
        'profile.update' => 'Ενημέρωσε το προφίλ',
        'profile.destroy' => 'Διέγραψε τον λογαριασμό',
        'portal.parent.absence' => 'Δήλωσε απουσία',
        'portal.parent.checkout' => 'Ξεκίνησε πληρωμή γονέα',
        'portal.parent.documents.store' => 'Ανέβασε έγγραφο αθλητή',
        'portal.coach.attendance' => 'Αποθήκευσε παρουσίες προπονητή',
        'portal.coach.announcements.store' => 'Έστειλε ανακοίνωση προπονητή',
        'portal.coach.progress.store' => 'Κατέγραψε πρόοδο από την πύλη προπονητή',
        'platform.settings.update' => 'Αποθήκευσε ρυθμίσεις πλατφόρμας',
        'platform.users.store' => 'Πρόσθεσε χρήστη πλατφόρμας',
        'platform.users.enter' => 'Μπήκε ως χρήστης συλλόγου',
        'platform.users.leave' => 'Βγήκε από προβολή χρήστη',
        'platform.users.destroy' => 'Διέγραψε χρήστη πλατφόρμας',
        'platform.clubs.activate' => 'Ενεργοποίησε σύλλογο',
        'platform.clubs.destroy' => 'Διέγραψε σύλλογο',
        'platform.clubs.license' => 'Ενημέρωσε άδεια συλλόγου',
        'platform.waitlist.store' => 'Πρόσθεσε αίτηση αναμονής',
        'platform.waitlist.update' => 'Ενημέρωσε αίτηση αναμονής',
        'platform.waitlist.destroy' => 'Διέγραψε αίτηση αναμονής',
        'platform.chat.reply' => 'Απάντησε σε συνομιλία συλλόγου',
        'platform.chat.close' => 'Έκλεισε συνομιλία συλλόγου',
        'platform.chat.destroy' => 'Διέγραψε συνομιλία συλλόγου',
        'admin.support-chat.store' => 'Άνοιξε συνομιλία με την πλατφόρμα',
        'admin.support-chat.reply' => 'Έστειλε μήνυμα στην πλατφόρμα',
        'admin.support-chat.close' => 'Έκλεισε συνομιλία με την πλατφόρμα',
        'platform.license-packages.store' => 'Πρόσθεσε πακέτο άδειας',
        'platform.license-packages.destroy' => 'Διέγραψε πακέτο άδειας',
        'platform.hosting.update' => 'Ενημέρωσε κόστος hosting',
        'platform.backup.run' => 'Έτρεξε αντίγραφο πλατφόρμας',
        'platform.backup.schedule' => 'Αποθήκευσε πρόγραμμα αντιγράφων πλατφόρμας',
        'activity.client' => 'Άλλαξε ενότητα στην οθόνη',
    ];

    public function pageLabel(string $routeName): string
    {
        if (isset(self::PAGES[$routeName])) {
            return self::PAGES[$routeName];
        }

        $parts = explode('.', $routeName);
        while (count($parts) > 1) {
            array_pop($parts);
            $prefix = implode('.', $parts);
            if (isset(self::PAGES[$prefix.'.index'])) {
                return self::PAGES[$prefix.'.index'];
            }
            if (isset(self::PAGES[$prefix])) {
                return self::PAGES[$prefix];
            }
        }

        return 'τη σελίδα '.$this->fallback($routeName);
    }

    public function viewSummary(string $routeName): string
    {
        $verb = $this->isExport($routeName) ? 'Εξήγαγε από ' : 'Άνοιξε ';

        return $verb.$this->pageLabel($routeName);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function viewDescription(string $routeName, array $query): string
    {
        $bits = $this->filterBits($routeName, $query);
        $summary = $this->viewSummary($routeName);

        if ($bits === []) {
            return $summary.'.';
        }

        return $summary.', '.implode(', ', $bits).'.';
    }

    public function actionLabel(string $routeName): string
    {
        if (isset(self::ACTIONS[$routeName])) {
            return self::ACTIONS[$routeName];
        }

        $page = $this->pageLabel($routeName);
        $verb = match (true) {
            str_contains($routeName, 'destroy') => 'Διέγραψε καταχώριση',
            str_ends_with($routeName, '.update') => 'Ενημέρωσε καταχώριση',
            str_ends_with($routeName, '.store') => 'Καταχώρισε',
            default => 'Ολοκλήρωσε ενέργεια',
        };

        return $verb.' σε '.$page;
    }

    public function isExport(string $routeName): bool
    {
        return str_contains($routeName, 'export') || str_contains($routeName, 'download');
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<string>
     */
    private function filterBits(string $routeName, array $query): array
    {
        $bits = [];

        foreach ($query as $key => $value) {
            if (! is_string($key) || in_array($key, ['password', 'token', '_token', 'amka', 'page'], true)) {
                continue;
            }
            if (! is_scalar($value) || (string) $value === '') {
                continue;
            }

            $label = $this->filterLabel($routeName, $key, (string) $value);
            if ($label !== null) {
                $bits[] = $label;
            }
        }

        return $bits;
    }

    private function filterLabel(string $routeName, string $key, string $value): ?string
    {
        if ($key === 'tab') {
            $tab = $this->tabLabel($routeName, $value);

            return $tab !== null ? 'καρτέλα '.$tab : null;
        }

        if ($key === 'status') {
            return match ($value) {
                'active' => 'κατάσταση Ενεργός',
                'trial' => 'κατάσταση Δοκιμαστικός',
                'inactive' => 'κατάσταση Ανενεργός',
                'pending' => 'φίλτρο εκκρεμή',
                'approved' => 'φίλτρο εγκεκριμένα',
                'rejected' => 'φίλτρο απορριφθέντα',
                'valid' => 'κατάσταση Εκδοθείσες',
                'voided' => 'κατάσταση Ακυρωμένες',
                'all' => null,
                default => null,
            };
        }

        if ($key === 'kind') {
            return match ($value) {
                'subscription' => 'είδος Συνδρομές',
                'rental' => 'είδος Ενοικιάσεις',
                'other' => 'είδος Άλλο',
                'all' => null,
                default => null,
            };
        }

        if (in_array($key, ['q', 'search'], true)) {
            return 'αναζήτηση '.Str::limit($value, 40, '');
        }

        if ($key === 'date') {
            return 'ημερομηνία '.$value;
        }

        if ($key === 'date_from') {
            return 'από '.$value;
        }

        if ($key === 'date_to') {
            return 'έως '.$value;
        }

        if ($key === 'series') {
            return 'σειρά '.$value;
        }

        if ($key === 'month') {
            return 'μήνας '.$value;
        }

        if ($key === 'year') {
            return 'έτος '.$value;
        }

        return null;
    }

    private function tabLabel(string $routeName, string $tab): ?string
    {
        $settings = [
            'club' => 'Σύλλογος',
            'users' => 'Χρήστες',
            'publicRegistration' => 'Δημόσια εγγραφή',
            'payments' => 'Πληρωμές',
            'facilities' => 'Γήπεδο',
            'email' => 'Email',
            'sms' => 'SMS',
            'password' => 'Κωδικός',
            'associations' => 'Σωματείο',
            'sports' => 'Άθλημα',
            'seasons' => 'Σεζόν',
            'sizes' => 'Μεγεθολόγιο',
            'clothing' => 'Πακέτο ρουχισμού',
            'discounts' => 'Λόγοι έκπτωσης',
            'terms' => 'Όροι',
            'amka' => 'GDPR',
            'backup' => 'Αντίγραφο ασφαλείας',
            'viva' => 'Πληρωμές',
            'stripe' => 'Πληρωμές',
            'eurobank' => 'Πληρωμές',
        ];
        $receipts = [
            'registry' => 'Μητρώο',
            'numbering' => 'Αρίθμηση',
        ];
        $classes = [
            'active' => 'Ενεργά',
            'inactive' => 'Μη ενεργά',
        ];
        $finance = [
            'analysis' => 'Ανάλυση',
            'revenues' => 'Έσοδα',
            'expenses' => 'Έξοδα',
            'accounts' => 'Ταμεία',
            'balance' => 'Ισοζύγιο',
            'budget' => 'Προϋπολογισμός',
            'reports' => 'Αναφορές',
        ];

        return match ($routeName) {
            'admin.settings.index' => $settings[$tab] ?? null,
            'admin.receipts.index' => $receipts[$tab] ?? null,
            'admin.classes.index' => $classes[$tab] ?? null,
            'admin.finance.index' => $finance[$tab] ?? null,
            default => null,
        };
    }

    private function fallback(string $routeName): string
    {
        $label = str_replace(['admin.', 'platform.', 'portal.', '.', '-', '_'], ['', '', '', ' ', ' ', ' '], $routeName);

        return Str::of($label)->squish()->lower()->toString() ?: 'εφαρμογής';
    }
}
