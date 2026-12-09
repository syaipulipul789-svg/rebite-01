<?php

namespace App\Providers;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\ProductCategory;
use App\Enums\RentalRequestStatus;
use App\Enums\ShiftStatus;
use App\Enums\UnitStatus;
use App\Models\Booking;
use App\Models\RentalRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Lazy loading dibiarkan aktif: beberapa helper display (audit logger,
        // rekap shift, transform API) memang memuat relasi secara lazily dan
        // aplikasi ini belum memakai N+1 yang mengganggu.
        Model::preventLazyLoading(false);
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        View::composer('layouts.app', function ($view) {
            $user = auth()->user();

            $view->with([
                'pendingNavBookingsCount' => $user?->isCashier()
                ? Booking::query()->where('status', BookingStatus::PENDING)->count()
                : 0,
                'pendingNavRentalRequestsCount' => $user?->isStaff()
                    ? RentalRequest::query()->where('status', RentalRequestStatus::PENDING)->count()
                    : 0,
            ]);
        });

        View::composer('*', function ($view) {
            $view->with([
                'appName' => config('app.name'),
                'unitStatusOptions' => UnitStatus::options(),
                'paymentMethodOptions' => PaymentMethod::options(),
                'productCategoryOptions' => ProductCategory::options(),
                'shiftStatusOptions' => ShiftStatus::options(),
            ]);
        });
    }
}
