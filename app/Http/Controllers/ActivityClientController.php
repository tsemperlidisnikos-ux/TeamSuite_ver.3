<?php

namespace App\Http\Controllers;

use App\Models\ClubActivityLog;
use App\Services\Audit\ClubActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class ActivityClientController extends Controller
{
    public function store(Request $request): Response
    {
        $data = $request->validate([
            'page' => ['required', 'string', 'max:120'],
            'label' => ['required', 'string', 'max:120'],
        ]);

        $clubId = $request->user()?->active_club_id;
        abort_unless(is_string($clubId) && $clubId !== '', 403);

        $page = Str::of(strip_tags($data['page']))->squish()->limit(120, '')->toString();
        $label = Str::of(strip_tags($data['label']))->squish()->limit(120, '')->toString();
        abort_if($page === '' || $label === '', 422);

        $recent = ClubActivityLog::query()
            ->where('club_id', $clubId)
            ->where('user_id', $request->user()?->id)
            ->where('action', 'ui.view')
            ->where('occurred_at', '>=', now()->subMinute())
            ->latest('occurred_at')
            ->first();

        if ($recent && ($recent->meta['page'] ?? '') === $page && ($recent->meta['tab'] ?? '') === $label) {
            return response()->noContent();
        }

        app(ClubActivityLogger::class)->record(
            $clubId,
            'ui.view',
            'Άνοιξε την ενότητα '.$label,
            'Άνοιξε την ενότητα '.$label.' στη σελίδα '.$page.'.',
            null,
            null,
            [
                'kind' => 'read',
                'page' => $page,
                'tab' => $label,
                'result' => 'Η προβολή καταγράφηκε.',
            ],
        );

        return response()->noContent();
    }
}
