<?php

namespace App\Http\Middleware;

use App\Models\AcademyClass;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\ClubActivityLog;
use App\Services\Audit\ClubActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RecordClubActivityTrail
{
    /**
     * @var array<string, array{action: string, summary: string, kind: string}>
     */
    private const READS = [
        'admin.athletes.show' => ['action' => 'athlete.view', 'summary' => 'Άνοιξε καρτέλα αθλητή', 'kind' => 'read'],
        'admin.athlete-documents.index' => ['action' => 'document.list.view', 'summary' => 'Άνοιξε τη λίστα εγγράφων αθλητών', 'kind' => 'read'],
        'admin.classes.show' => ['action' => 'class.view', 'summary' => 'Άνοιξε καρτέλα τμήματος', 'kind' => 'read'],
        'admin.finance.index' => ['action' => 'finance.view', 'summary' => 'Άνοιξε τα οικονομικά', 'kind' => 'read'],
        'admin.athletes.export' => ['action' => 'athlete.export', 'summary' => 'Εξήγαγε CSV αθλητών', 'kind' => 'export'],
        'admin.finance.reports.export' => ['action' => 'finance.export', 'summary' => 'Εξήγαγε αναφορές οικονομικών', 'kind' => 'export'],
        'admin.finance.balance.export' => ['action' => 'finance.balance.export', 'summary' => 'Εξήγαγε ισοζύγιο', 'kind' => 'export'],
        'admin.warehouse.export' => ['action' => 'warehouse.export', 'summary' => 'Εξήγαγε αποθήκη', 'kind' => 'export'],
        'admin.receipts.export' => ['action' => 'receipt.export', 'summary' => 'Εξήγαγε αποδείξεις', 'kind' => 'export'],
        'admin.settings.backup.index' => ['action' => 'backup.view', 'summary' => 'Άνοιξε τα αντίγραφα ασφαλείας', 'kind' => 'read'],
        'admin.settings.backup.download' => ['action' => 'backup.download', 'summary' => 'Κατέβασε αντίγραφο ασφαλείας', 'kind' => 'export'],
        'admin.settings.gdpr.dsar' => ['action' => 'gdpr.export', 'summary' => 'Εξήγαγε στοιχεία GDPR αθλητή', 'kind' => 'export'],
        'admin.activity.export' => ['action' => 'activity.export', 'summary' => 'Εξήγαγε το ημερολόγιο κινήσεων', 'kind' => 'export'],
        'athlete-documents.file' => ['action' => 'document.view', 'summary' => 'Άνοιξε αρχείο εγγράφου αθλητή', 'kind' => 'read'],
    ];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            $this->record($request, $response);
        } catch (Throwable $e) {
            report($e);
        }

        return $response;
    }

    private function record(Request $request, Response $response): void
    {
        if (ClubActivityLogger::isSilenced() || ! Auth::check()) {
            return;
        }

        $clubId = $this->clubId($request);
        if ($clubId === null) {
            return;
        }

        $routeName = (string) ($request->route()?->getName() ?? '');
        if ($routeName === '' || str_starts_with($routeName, 'platform.activity.')) {
            return;
        }

        if (str_starts_with($routeName, 'admin.activity.') && $routeName !== 'admin.activity.export') {
            return;
        }

        if ($request->isMethod('GET') && isset(self::READS[$routeName]) && $response->getStatusCode() < 400) {
            $this->recordRead($request, $clubId, $routeName);

            return;
        }

        if ($request->isMethodSafe()) {
            return;
        }

        if ($this->failed($request, $response)) {
            $this->recordFailure($request, $clubId, $routeName, $response);
        }
    }

    private function recordRead(Request $request, string $clubId, string $routeName): void
    {
        $definition = self::READS[$routeName];
        $subjectId = $this->subjectId($request);
        $tab = trim((string) $request->query('tab', ''));
        if ($routeName === 'admin.athlete-documents.index') {
            $tab = trim((string) $request->query('status', 'pending'));
        }
        $recent = ClubActivityLog::query()
            ->where('club_id', $clubId)
            ->where('user_id', Auth::id())
            ->where('action', $definition['action'])
            ->where('subject_id', $subjectId)
            ->where('occurred_at', '>=', now()->subMinute())
            ->latest('occurred_at')
            ->first();

        if ($recent && (($recent->meta['tab'] ?? '') === $tab)) {
            return;
        }

        $description = $this->readDescription($request, $routeName, $tab);

        app(ClubActivityLogger::class)->record(
            $clubId,
            $definition['action'],
            $definition['summary'],
            $description,
            match ($routeName) {
                'admin.athletes.show' => 'athlete',
                'admin.classes.show' => 'class',
                default => null,
            },
            $subjectId,
            [
                'kind' => $definition['kind'],
                'tab' => $tab,
                'result' => $definition['kind'] === 'export' ? 'Η εξαγωγή ολοκληρώθηκε.' : 'Η προβολή καταγράφηκε.',
            ],
        );
    }

    private function recordFailure(Request $request, string $clubId, string $routeName, Response $response): void
    {
        $reason = $this->failureReason($request, $response);
        $page = $routeName !== '' ? $routeName : $request->path();

        app(ClubActivityLogger::class)->record(
            $clubId,
            'request.failed',
            'Η ενέργεια απορρίφθηκε',
            'Στη σελίδα '.$page.' η ενέργεια δεν ολοκληρώθηκε. '.$reason,
            null,
            null,
            [
                'kind' => 'failed',
                'status' => $response->getStatusCode(),
                'result' => $reason,
            ],
        );
    }

    private function failed(Request $request, Response $response): bool
    {
        if ($response->getStatusCode() >= 400) {
            return true;
        }

        $errors = $request->session()->get('errors');

        return $errors instanceof ViewErrorBag && $errors->any();
    }

    private function failureReason(Request $request, Response $response): string
    {
        $errors = $request->session()->get('errors');
        if ($errors instanceof ViewErrorBag && $errors->any()) {
            $bag = $errors->getBag('default');
            $first = $bag instanceof MessageBag ? $bag->first() : null;
            if (is_string($first) && $first !== '') {
                return $first;
            }
        }

        if ($response->getStatusCode() === 403) {
            return 'Δεν υπάρχει δικαίωμα για αυτή την ενέργεια.';
        }

        return 'Κωδικός απόκρισης '.$response->getStatusCode().'.';
    }

    private function readDescription(Request $request, string $routeName, string $tab): string
    {
        if ($routeName === 'admin.athletes.show') {
            $athlete = Athlete::query()->withoutGlobalScopes()->find($request->route('id'));
            $name = $athlete ? trim($athlete->last_name.' '.$athlete->first_name) : 'αθλητή';
            $tabLabel = match ($tab) {
                'health' => 'Υγεία',
                'identity' => 'ΑΜΚΑ',
                'fees' => 'Συνδρομές',
                'gdpr' => 'GDPR',
                'personal' => 'Προσωπικά',
                default => $tab !== '' ? $tab : 'Προσωπικά',
            };

            return 'Άνοιξε την καρτέλα του αθλητή '.$name.', ενότητα '.$tabLabel.'.';
        }

        if ($routeName === 'admin.athlete-documents.index') {
            $status = match ($tab) {
                'approved' => 'εγκεκριμένα',
                'rejected' => 'απορριφθέντα',
                'all' => 'όλα',
                default => 'εκκρεμή',
            };

            return 'Άνοιξε τη λίστα εγγράφων αθλητών με φίλτρο '.$status.'.';
        }

        if ($routeName === 'admin.classes.show') {
            $class = AcademyClass::query()->withoutGlobalScopes()->find($request->route('id'));
            $name = trim((string) ($class?->name ?? '')) ?: 'τμήματος';

            return 'Άνοιξε την καρτέλα του τμήματος '.$name.'.';
        }

        if ($routeName === 'admin.finance.index') {
            $tabLabel = match ($tab) {
                'revenues' => 'Έσοδα',
                'expenses' => 'Έξοδα',
                'accounts' => 'Ταμεία',
                'balance' => 'Ισοζύγιο',
                'budget' => 'Προϋπολογισμός',
                'reports' => 'Αναφορές',
                default => 'Ανάλυση',
            };

            return 'Άνοιξε τα οικονομικά, καρτέλα '.$tabLabel.'.';
        }

        if ($routeName === 'admin.settings.gdpr.dsar') {
            $athlete = Athlete::query()->withoutGlobalScopes()->find($request->route('athleteId'));
            $name = $athlete ? trim($athlete->last_name.' '.$athlete->first_name) : 'αθλητή';

            return 'Εξήγαγε τα στοιχεία GDPR του αθλητή '.$name.'.';
        }

        return self::READS[$routeName]['summary'].'.';
    }

    private function subjectId(Request $request): ?string
    {
        foreach (['id', 'athleteId'] as $key) {
            $value = $request->route($key);
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    private function clubId(Request $request): ?string
    {
        $club = $request->attributes->get('currentClub');
        if ($club instanceof Club) {
            return (string) $club->id;
        }

        $clubId = $request->user()?->active_club_id;

        return is_string($clubId) && $clubId !== '' ? $clubId : null;
    }
}
