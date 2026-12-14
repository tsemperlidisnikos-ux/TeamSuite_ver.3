<?php

namespace App\Jobs;

use App\Models\Club;
use App\Services\Audit\ClubActivityLogExporter;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ExportClubActivityDailyJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public function __construct(
        public ?string $date = null,
    ) {}

    public function handle(ClubActivityLogExporter $exporter): void
    {
        $day = $this->date
            ? Carbon::parse($this->date, config('app.timezone'))->startOfDay()
            : now(config('app.timezone'))->subDay()->startOfDay();

        Club::query()->where('is_active', true)->each(function (Club $club) use ($exporter, $day) {
            try {
                $path = $exporter->writeDailyFile($club, $day);
                if ($path) {
                    Log::info('Club activity daily file written', [
                        'club_id' => $club->id,
                        'path' => $path,
                        'date' => $day->toDateString(),
                    ]);
                }
            } catch (\Throwable $e) {
                report($e);
                Log::error('Club activity daily export failed', [
                    'club_id' => $club->id,
                    'date' => $day->toDateString(),
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }
}
