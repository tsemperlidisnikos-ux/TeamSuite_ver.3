<?php

namespace App\Providers;

use App\Models\AcademyClass;
use App\Models\Association;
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
use App\Models\Revenue;
use App\Models\ScheduleSlot;
use App\Models\Sport;
use App\Models\SportMatch;
use App\Models\StaffMember;
use App\Models\StockMovement;
use App\Models\Training;
use App\Models\WarehouseProduct;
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
            AthleteTransaction::class,
            AcademyClass::class,
            Training::class,
            Attendance::class,
            SportMatch::class,
            Facility::class,
            Coach::class,
            StaffMember::class,
            ClubMember::class,
            WarehouseProduct::class,
            FeeChargeTemplate::class,
            Revenue::class,
            Expense::class,
            ScheduleSlot::class,
            Sport::class,
            Association::class,
            PartnerBusiness::class,
            DocumentProtocolEntry::class,
            RegistrationApplication::class,
            ParentAthleteLink::class,
            StockMovement::class,
            GalleryPhoto::class,
            DiscountReason::class,
            BudgetLine::class,
            ClosedFinanceMonth::class,
            ReceiptIssue::class,
            ClubSeason::class,
            ProgressReport::class,
        ];

        $observer = ClubAuditableObserver::class;
        foreach ($models as $model) {
            if (class_exists($model)) {
                $model::observe($observer);
            }
        }
    }
}
