<?php

namespace App\Observers;

use App\Services\Audit\ClubActivityLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ClubAuditableObserver
{
    /** @var array<class-string<Model>, array{label: string, type: string}> */
    /** Models with rich manual logs (athlete/announcement/rental) are omitted to avoid duplicates. */
    private const MODELS = [
        \App\Models\AthleteTransaction::class => ['label' => 'συναλλαγής', 'type' => 'transaction'],
        \App\Models\AcademyClass::class => ['label' => 'τμήματος', 'type' => 'class'],
        \App\Models\Training::class => ['label' => 'προπόνησης', 'type' => 'training'],
        \App\Models\Attendance::class => ['label' => 'παρουσίας', 'type' => 'attendance'],
        \App\Models\SportMatch::class => ['label' => 'αγώνα', 'type' => 'match'],
        \App\Models\Facility::class => ['label' => 'γηπέδου', 'type' => 'facility'],
        \App\Models\Coach::class => ['label' => 'προπονητή', 'type' => 'coach'],
        \App\Models\StaffMember::class => ['label' => 'προσωπικού', 'type' => 'staff'],
        \App\Models\ClubMember::class => ['label' => 'μέλους', 'type' => 'member'],
        \App\Models\WarehouseProduct::class => ['label' => 'προϊόντος αποθήκης', 'type' => 'warehouse'],
        \App\Models\FeeChargeTemplate::class => ['label' => 'προτύπου χρέωσης', 'type' => 'fee_template'],
        \App\Models\Revenue::class => ['label' => 'εσόδου', 'type' => 'revenue'],
        \App\Models\Expense::class => ['label' => 'εξόδου', 'type' => 'expense'],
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
                if (in_array($field, ['password', 'remember_token', 'meta'], true)) {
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
        if ($model instanceof \App\Models\Athlete) {
            return trim(($model->last_name ?? '').' '.($model->first_name ?? ''));
        }
        if ($model instanceof \App\Models\AthleteTransaction) {
            $type = $model->type === 'payment' ? 'πληρωμή' : ($model->type === 'charge' ? 'χρέωση' : (string) $model->type);
            $amount = number_format((float) ($model->amount ?? 0), 2, ',', '.');

            return $type.' '.$amount.' € · μήνας '.((string) ($model->month ?? '—')).'/'.((string) ($model->year ?? '—'));
        }
        if (isset($model->name) && is_string($model->name) && $model->name !== '') {
            return $model->name;
        }
        if (isset($model->title) && is_string($model->title) && $model->title !== '') {
            return $model->title;
        }
        if ($model instanceof \App\Models\SportMatch) {
            return trim((string) ($model->opponent ?? $model->getAttribute('opponent') ?? 'Αγώνας'));
        }
        if ($model instanceof \App\Models\RentalBooking) {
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
