<?php

namespace App\Observers;

use App\Models\AcademyClass;
use App\Models\Association;
use App\Models\Athlete;
use App\Models\AthleteTransaction;
use App\Models\Attendance;
use App\Models\BudgetLine;
use App\Models\ClosedFinanceMonth;
use App\Models\ClubMember;
use App\Models\ClubSeason;
use App\Models\Coach;
use App\Models\DiscountReason;
use App\Models\DocumentProtocolEntry;
use App\Models\Expense;
use App\Models\Facility;
use App\Models\FeeChargeTemplate;
use App\Models\GalleryPhoto;
use App\Models\ParentAthleteLink;
use App\Models\PartnerBusiness;
use App\Models\ProgressReport;
use App\Models\ReceiptIssue;
use App\Models\RegistrationApplication;
use App\Models\RentalBooking;
use App\Models\Revenue;
use App\Models\ScheduleSlot;
use App\Models\Sport;
use App\Models\SportMatch;
use App\Models\StaffMember;
use App\Models\StockMovement;
use App\Models\Training;
use App\Models\WarehouseProduct;
use App\Services\Audit\ClubActivityLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ClubAuditableObserver
{
    /**
     * Models with rich manual logs (athlete/announcement/rental) are omitted to avoid duplicates.
     *
     * @var array<class-string<Model>, array{label: string, type: string}>
     */
    private const MODELS = [
        AthleteTransaction::class => ['label' => 'συναλλαγής', 'type' => 'transaction'],
        AcademyClass::class => ['label' => 'τμήματος', 'type' => 'class'],
        Training::class => ['label' => 'προπόνησης', 'type' => 'training'],
        Attendance::class => ['label' => 'παρουσίας', 'type' => 'attendance'],
        SportMatch::class => ['label' => 'αγώνα', 'type' => 'match'],
        Facility::class => ['label' => 'γηπέδου', 'type' => 'facility'],
        Coach::class => ['label' => 'προπονητή', 'type' => 'coach'],
        StaffMember::class => ['label' => 'προσωπικού', 'type' => 'staff'],
        ClubMember::class => ['label' => 'μέλους', 'type' => 'member'],
        WarehouseProduct::class => ['label' => 'προϊόντος αποθήκης', 'type' => 'warehouse'],
        FeeChargeTemplate::class => ['label' => 'προτύπου χρέωσης', 'type' => 'fee_template'],
        Revenue::class => ['label' => 'εσόδου', 'type' => 'revenue'],
        Expense::class => ['label' => 'εξόδου', 'type' => 'expense'],
        ScheduleSlot::class => ['label' => 'προγράμματος', 'type' => 'schedule'],
        Sport::class => ['label' => 'αθλήματος', 'type' => 'sport'],
        Association::class => ['label' => 'σωματείου', 'type' => 'association'],
        PartnerBusiness::class => ['label' => 'συνεργάτη', 'type' => 'partner'],
        DocumentProtocolEntry::class => ['label' => 'πρωτοκόλλου', 'type' => 'protocol'],
        RegistrationApplication::class => ['label' => 'αίτησης εγγραφής', 'type' => 'registration'],
        ParentAthleteLink::class => ['label' => 'σύνδεσης γονέα', 'type' => 'parent_link'],
        StockMovement::class => ['label' => 'κίνησης αποθήκης', 'type' => 'stock'],
        GalleryPhoto::class => ['label' => 'φωτογραφίας', 'type' => 'photo'],
        DiscountReason::class => ['label' => 'λόγου έκπτωσης', 'type' => 'discount'],
        BudgetLine::class => ['label' => 'γραμμής προϋπολογισμού', 'type' => 'budget'],
        ClosedFinanceMonth::class => ['label' => 'κλεισίματος μήνα', 'type' => 'finance_month'],
        ReceiptIssue::class => ['label' => 'απόδειξης', 'type' => 'receipt'],
        ClubSeason::class => ['label' => 'σεζόν', 'type' => 'season'],
        ProgressReport::class => ['label' => 'αναφοράς προόδου', 'type' => 'progress'],
    ];

    public function created(Model $model): void
    {
        $this->write($model, 'created', 'Δημιούργησε', []);
    }

    public function updated(Model $model): void
    {
        $changes = $model->getChanges();
        unset($changes['updated_at'], $changes['created_at']);
        if ($changes === []) {
            return;
        }
        $this->write($model, 'updated', 'Ενημέρωσε', $changes);
    }

    public function deleted(Model $model): void
    {
        $this->write($model, 'deleted', 'Διέγραψε', []);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function write(Model $model, string $verb, string $summaryVerb, array $changes): void
    {
        $meta = self::MODELS[$model::class] ?? null;
        if ($meta === null) {
            return;
        }

        $clubId = $this->resolveClubId($model);
        if ($clubId === null) {
            return;
        }

        $label = $this->subjectLabel($model);
        $action = $meta['type'].'.'.$verb;
        $summary = trim($summaryVerb.' '.$meta['label']);
        $description = $label !== '' ? $label : class_basename($model).' #'.$model->getKey();

        if ($changes !== []) {
            $bits = [];
            foreach (array_slice($changes, 0, 12, true) as $field => $newValue) {
                if (in_array($field, ['password', 'remember_token', 'meta', 'smtp', 'sms', 'push', 'viva', 'stripe', 'eurobank'], true)) {
                    continue;
                }
                $old = $model->getOriginal($field);
                $bits[] = $field.': «'.$this->stringify($old).'» → «'.$this->stringify($newValue).'»';
            }
            if ($bits !== []) {
                $description .= ' · '.implode(' · ', $bits);
            }
        }

        app(ClubActivityLogger::class)->record(
            $clubId,
            $action,
            $summary,
            Str::limit($description, 2000, '…'),
            $meta['type'],
            (string) $model->getKey(),
            $changes === [] ? [] : ['changed_fields' => array_keys($changes)],
        );
    }

    private function resolveClubId(Model $model): ?string
    {
        $clubId = $model->getAttribute('club_id');
        if (is_string($clubId) && $clubId !== '') {
            return $clubId;
        }

        return null;
    }

    private function subjectLabel(Model $model): string
    {
        if ($model instanceof Athlete) {
            return trim(($model->last_name ?? '').' '.($model->first_name ?? ''));
        }
        if ($model instanceof AthleteTransaction) {
            $type = $model->type === 'payment' ? 'πληρωμή' : ($model->type === 'charge' ? 'χρέωση' : (string) $model->type);
            $amount = number_format((float) ($model->amount ?? 0), 2, ',', '.');

            return $type.' '.$amount.' € · μήνας '.((string) ($model->month ?? '—')).'/'.((string) ($model->year ?? '—'));
        }
        if ($model instanceof Revenue || $model instanceof Expense) {
            $amount = number_format((float) ($model->amount ?? 0), 2, ',', '.');
            $cat = (string) ($model->category ?? '');
            $desc = (string) ($model->description ?? '');

            return trim($amount.' €'.($cat !== '' ? ' · '.$cat : '').($desc !== '' ? ' · '.$desc : ''));
        }
        if ($model instanceof Coach || $model instanceof StaffMember) {
            return trim(($model->last_name ?? '').' '.($model->first_name ?? ''));
        }
        if ($model instanceof RegistrationApplication) {
            $snap = is_array($model->form_snapshot) ? $model->form_snapshot : [];
            $name = trim(($snap['last_name'] ?? $snap['lastName'] ?? '').' '.($snap['first_name'] ?? $snap['firstName'] ?? ''));

            return ($name !== '' ? $name.' · ' : '').'κατάσταση '.((string) ($model->status ?? '—'));
        }
        if (isset($model->name) && is_string($model->name) && $model->name !== '') {
            return $model->name;
        }
        if (isset($model->title) && is_string($model->title) && $model->title !== '') {
            return $model->title;
        }
        if ($model instanceof SportMatch) {
            return trim((string) ($model->opponent ?? $model->getAttribute('opponent') ?? 'Αγώνας'));
        }
        if ($model instanceof RentalBooking) {
            return trim((string) ($model->customer_name ?? 'Κράτηση'));
        }

        return '';
    }

    private function stringify(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'ναι' : 'όχι';
        }
        if (is_scalar($value)) {
            return Str::limit((string) $value, 80, '…');
        }
        if (is_array($value)) {
            return Str::limit(json_encode($value, JSON_UNESCAPED_UNICODE) ?: '', 80, '…');
        }

        return '…';
    }
}
