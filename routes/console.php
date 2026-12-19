<?php

use App\Jobs\CheckHostingBalanceJob;
use App\Jobs\ExportClubActivityDailyJob;
use App\Jobs\GdprRetentionJob;
use App\Jobs\GenerateFeeChargesJob;
use App\Jobs\HealthCardNoticeJob;
use App\Jobs\WarehouseLowStockJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new GenerateFeeChargesJob)->dailyAt('06:00');
Schedule::job(new HealthCardNoticeJob)->dailyAt('07:00');
Schedule::job(new WarehouseLowStockJob)->dailyAt('08:00');
Schedule::job(new GdprRetentionJob)->dailyAt('03:30');
Schedule::command('platform:run-due-backups')->everyMinute()->withoutOverlapping(10);
Schedule::job(new ExportClubActivityDailyJob)->dailyAt('00:30')->withoutOverlapping();
Schedule::job(new CheckHostingBalanceJob)->dailyAt('09:00')->withoutOverlapping();
