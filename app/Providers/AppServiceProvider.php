<?php

namespace App\Providers;

use App\Services\Legacy\NotificationSummaryService;
use App\Services\Legacy\PeriodicidadMantenimientoService;
use App\Services\SemestreService;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->singleton(PeriodicidadMantenimientoService::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        View::composer('panel.partials.topbar-saas', function ($view): void {
            $module=$view->getData()['module'] ?? 'ti';
            if ($module === 'sgi') {
                if (auth()->check() && auth()->user()->can('sgi.read')) {
                    $view->with('notificationSummary',app(\App\Services\Sgi\NotificationService::class)->summary(auth()->guard(),now('America/Bogota')->format('Y-m-d')));
                }
                return;
            }
            if ($module === 'config') {
                return;
            }
            $periodo = app(SemestreService::class)->desdeRequest(request());

            $view->with('notificationSummary', app(NotificationSummaryService::class)->resumen($periodo));
        });
    }
}
