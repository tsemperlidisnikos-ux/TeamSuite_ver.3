<?php

namespace App\Providers;

use App\Observers\ClubAuditableObserver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        $appUrl = (string) config('app.url');
        if (str_starts_with($appUrl, 'https://')) {
            URL::forceScheme('https');
        }

        $this->registerClubAuditObservers();
    }

    private function registerClubAuditObservers(): void
    {
        /** @var list<class-string<Model>> $models */
        $models = [
            \App\Models\AthleteTransaction::class,
            \App\Models\AcademyClass::class,
            \App\Models\Training::class,
            \App\Models\Attendance::class,
            \App\Models\SportMatch::class,
            \App\Models\Facility::class,
            \App\Models\Coach::class,
            \App\Models\StaffMember::class,
            \App\Models\ClubMember::class,
            \App\Models\WarehouseProduct::class,
            \App\Models\FeeChargeTemplate::class,
            \App\Models\Revenue::class,
            \App\Models\Expense::class,
        ];

        $observer = ClubAuditableObserver::class;
        foreach ($models as $model) {
            if (class_exists($model)) {
                $model::observe($observer);
            }
        }
    }
}
