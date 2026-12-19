<?php

namespace App\Http\Controllers;

use App\Services\Backup\ClubBackupProgress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClubBackupStatusController extends Controller
{
    public function __invoke(Request $request, ClubBackupProgress $progress): JsonResponse
    {
        $clubId = $request->attributes->get('currentClub')?->id
            ?? $request->user()?->active_club_id;

        return response()->json($progress->noticeFor($clubId));
    }
}
