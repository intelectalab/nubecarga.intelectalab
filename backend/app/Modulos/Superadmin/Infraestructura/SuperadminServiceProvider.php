<?php

namespace App\Modulos\Superadmin\Infraestructura;

use App\Modulos\Superadmin\Interfaz\CrearSuperadminCommand;
use App\Modulos\Superadmin\Interfaz\ExigirQueAdministre;
use App\Modulos\Superadmin\Interfaz\ExigirSuperadmin;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class SuperadminServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->commands([CrearSuperadminCommand::class]);
        $this->loadViewsFrom(__DIR__.'/Correos', 'superadmin');
        Route::aliasMiddleware('superadmin', ExigirSuperadmin::class);
        Route::aliasMiddleware('superadmin.administra', ExigirQueAdministre::class);

        RateLimiter::for('superadmin-ingreso', fn (Request $r) => Limit::perMinute(20)->by('superadmin-ingreso:'.$r->ip()));
        RateLimiter::for('superadmin', fn (Request $r) => Limit::perMinute(300)->by('superadmin:'.$r->ip()));
        RateLimiter::for('superadmin-invitar', fn (Request $r) => Limit::perHour(30)->by('superadmin-invitar:'.$r->ip()));
    }
}
