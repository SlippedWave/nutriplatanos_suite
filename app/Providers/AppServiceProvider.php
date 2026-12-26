<?php

namespace App\Providers;

use App\Support\BusinessTime;
use Illuminate\Support\Carbon;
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
        // $model->created_at->toLocal()->format(...) shows a stored UTC time in business time.
        Carbon::macro('toLocal', fn () => $this->copy()->setTimezone(BusinessTime::timezone()));
    }
}
