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
        'platform.logins.index' => 'το ιστορικό συνδέσεων',
        'platform.license-packages.index' => 'τα πακέτα άδειας',
        'platform.backup.diagnostics' => 'τα διαγνωστικά αντιγράφων',
    ];

    /**
     * @var array<string, string>
     */
    private const ACTIONS = [
        'admin.athletes.store' => 'Δημιούργησε αθλητή',
        'admin.athletes.update' => 'Ενημέρωσε αθλητή',
        'admin.athletes.destroy' => 'Διέγραψε αθλητή',
        'admin.athletes.bulk' => 'Έκανε μαζική ενημέρωση αθλητών',
        'admin.athletes.import' => 'Εισήγαγε αθλητές',
        'admin.attendance.upsert' => 'Κατέγραψε παρουσία',
        'admin.attendance.mark-all' => 'Σημείωσε παρουσίες μαζικά',
        'admin.transactions.store' => 'Καταχώρισε συναλλαγή',
        'admin.fees.bulk-charge' => 'Χρέωσε συνδρομές μαζικά',
        'admin.settings.club.update' => 'Αποθήκευσε στοιχεία συλλόγου',
        'admin.settings.users.store' => 'Πρόσθεσε χρήστη συλλόγου',
        'admin.settings.users.update' => 'Ενημέρωσε χρήστη συλλόγου',
        'admin.settings.users.destroy' => 'Διέγραψε χρήστη συλλόγου',
        'profile.update' => 'Ενημέρωσε το προφίλ',
        'profile.destroy' => 'Διέγραψε τον λογαριασμό',
        'portal.parent.absence' => 'Δήλωσε απουσία',
        'portal.parent.documents.store' => 'Ανέβασε έγγραφο αθλητή',
        'portal.coach.attendance' => 'Αποθήκευσε παρουσίες προπονητή',
        'portal.coach.announcements.store' => 'Έστειλε ανακοίνωση προπονητή',
        'activity.client' => 'Άλλαξε ενότητα στην οθόνη',
    ];

    public function pageLabel(string $routeName): string
    {
        return self::PAGES[$routeName] ?? 'τη σελίδα '.$this->fallback($routeName);
    }

    public function actionLabel(string $routeName): string
    {
        return self::ACTIONS[$routeName] ?? 'Εκτέλεσε ενέργεια στη σελίδα '.$this->pageLabel($routeName);
    }

    public function isExport(string $routeName): bool
    {
        return str_contains($routeName, 'export') || str_contains($routeName, 'download');
    }

    private function fallback(string $routeName): string
    {
        $label = str_replace(['admin.', 'platform.', 'portal.', '.', '-', '_'], ['', '', '', ' ', ' ', ' '], $routeName);

        return Str::of($label)->squish()->lower()->toString() ?: 'εφαρμογής';
    }
}
