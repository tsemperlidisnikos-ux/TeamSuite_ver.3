<?php

namespace App\Services\Audit;

use Illuminate\Support\Str;

class ClubActivityNarrator
{
    /**
     * @var array<string, string>
     */
    private const LABELS = [
        'first_name' => 'Όνομα',
        'last_name' => 'Επώνυμο',
        'name' => 'Όνομα',
        'email' => 'Email',
        'phone' => 'Τηλέφωνο',
        'status' => 'Κατάσταση',
        'sport' => 'Άθλημα',
        'birth_date' => 'Ημερομηνία γέννησης',
        'monthly_fee' => 'Μηνιαία συνδρομή',
        'gender' => 'Φύλο',
        'guardian_name' => 'Κηδεμόνας',
        'guardian_phone' => 'Τηλέφωνο κηδεμόνα',
        'health_card' => 'Κάρτα υγείας',
        'health_card_expires' => 'Λήξη κάρτας υγείας',
        'gdpr_consent' => 'Συναίνεση GDPR',
        'amka' => 'ΑΜΚΑ',
        'allergies' => 'Αλλεργίες',
        'chronic_conditions' => 'Χρόνια νοσήματα',
        'medication' => 'Φαρμακευτική αγωγή',
        'blood_type' => 'Ομάδα αίματος',
        'doctor_name' => 'Θεράπων ιατρός',
        'doctor_phone' => 'Τηλέφωνο ιατρού',
        'amount' => 'Ποσό',
        'month' => 'Μήνας',
        'year' => 'Έτος',
        'type' => 'Τύπος',
        'comments' => 'Σχόλια',
        'category' => 'Κατηγορία',
        'description' => 'Περιγραφή',
        'title' => 'Τίτλος',
        'opponent' => 'Αντίπαλος',
        'starts_at' => 'Έναρξη',
        'ends_at' => 'Λήξη',
        'customer_name' => 'Πελάτης',
        'is_active' => 'Ενεργό',
        'role' => 'Ρόλος',
        'year_month' => 'Μήνας',
    ];

    /**
     * @var list<string>
     */
    private const SENSITIVE = [
        'password',
        'remember_token',
        'amka',
        'amka_encrypted',
        'amka_fingerprint',
        'allergies',
        'chronic_conditions',
        'medication',
        'blood_type',
        'doctor_name',
        'doctor_phone',
        'smtp',
        'sms',
        'push',
        'viva',
        'stripe',
        'eurobank',
        'meta',
    ];

    public function label(string $field): string
    {
        return self::LABELS[$field] ?? str_replace('_', ' ', $field);
    }

    public function isSensitive(string $field): bool
    {
        return in_array($field, self::SENSITIVE, true);
    }

    public function displayValue(string $field, mixed $value): string
    {
        if ($this->isSensitive($field)) {
            return filled($value) ? 'Κρυφό' : 'Κενό';
        }

        if ($value === null || $value === '') {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'ναι' : 'όχι';
        }

        if ($field === 'status') {
            return match ((string) $value) {
                'active' => 'Ενεργός',
                'inactive' => 'Ανενεργός',
                'trial' => 'Δοκιμαστικός',
                default => (string) $value,
            };
        }

        if (is_scalar($value)) {
            return Str::limit((string) $value, 120, '…');
        }

        return '…';
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return list<array{field: string, label: string, before: string, after: string}>
     */
    public function changeRows(object $model, array $changes): array
    {
        $rows = [];

        foreach (array_slice($changes, 0, 20, true) as $field => $newValue) {
            if (in_array($field, ['updated_at', 'created_at'], true)) {
                continue;
            }

            $old = is_callable([$model, 'getOriginal']) ? $model->getOriginal($field) : null;
            $rows[] = [
                'field' => (string) $field,
                'label' => $this->label((string) $field),
                'before' => $this->isSensitive((string) $field) ? 'Κρυφό' : $this->displayValue((string) $field, $old),
                'after' => $this->isSensitive((string) $field) ? 'Άλλαξε' : $this->displayValue((string) $field, $newValue),
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array{field: string, label: string, before: string, after: string}>  $rows
     */
    public function sentence(string $subject, array $rows): string
    {
        if ($rows === []) {
            return $subject;
        }

        $bits = [];
        foreach ($rows as $row) {
            if ($row['before'] === 'Κρυφό' || $row['after'] === 'Άλλαξε') {
                $bits[] = $row['label'].' άλλαξε και η τιμή δεν εμφανίζεται';

                continue;
            }

            $bits[] = $row['label'].' από '.$row['before'].' σε '.$row['after'];
        }

        return trim($subject.' · '.implode(' · ', $bits));
    }

    public function kindForAction(string $action): string
    {
        if (str_starts_with($action, 'auth.')) {
            return 'auth';
        }

        if (str_contains($action, '.view') || str_ends_with($action, '.view')) {
            return 'read';
        }

        if (str_contains($action, '.export') || str_contains($action, '.download')) {
            return 'export';
        }

        if (str_contains($action, '.failed') || str_ends_with($action, '.failed')) {
            return 'failed';
        }

        return 'change';
    }

    public function kindLabel(string $kind): string
    {
        return match ($kind) {
            'read' => 'Ανάγνωση',
            'export' => 'Εξαγωγή',
            'failed' => 'Αποτυχία',
            'auth' => 'Σύνδεση',
            default => 'Αλλαγή',
        };
    }
}
