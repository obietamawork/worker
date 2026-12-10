<?php

namespace App\Providers;

use App\Vacancies\Fetch\PageFetcher;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Satu pengambil halaman per job/permintaan: cache robots.txt dan jeda per domain berlaku
        // untuk halaman pantauan beserta semua link lowongannya.
        $this->app->scoped(PageFetcher::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
