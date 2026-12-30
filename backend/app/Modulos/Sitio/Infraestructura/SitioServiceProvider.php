<?php

namespace App\Modulos\Sitio\Infraestructura;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class SitioServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Correos', 'sitio');

        RateLimiter::for('sitio', fn (Request $r) => Limit::perMinute(300)->by('sitio:'.$r->ip()));
        // Por conexión, y un tope general por si el ataque viene de muchas a la vez.
        RateLimiter::for('solicitar-demo', fn (Request $r) => [
            Limit::perHour(10)->by('demo-ip:'.$r->ip()),
            Limit::perHour(300)->by('demo-total'),
        ]);
        // El libro no se le puede cerrar a nadie: el tope general es alto y solo frena un ataque.
        RateLimiter::for('reclamar', fn (Request $r) => [
            Limit::perHour(10)->by('reclamo-ip:'.$r->ip()),
            Limit::perHour(1000)->by('reclamo-total'),
        ]);
    }
}
