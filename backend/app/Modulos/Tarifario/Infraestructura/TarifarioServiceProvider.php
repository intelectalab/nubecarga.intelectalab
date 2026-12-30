<?php

namespace App\Modulos\Tarifario\Infraestructura;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class TarifarioServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Correos', 'tarifario');
        $this->loadViewsFrom(__DIR__.'/Pdf', 'tarifario-pdf');

        // Salen a direcciones que escribe la persona: el tope evita que una cuenta robada mande correos en masa.
        RateLimiter::for('enviar-cotizacion', fn (Request $r) => [
            Limit::perHour(30)->by('cotizacion-usuario:'.$r->user()->id),
            Limit::perHour(120)->by('cotizacion-tenant:'.$r->user()->tenant_id),
        ]);
        // Armar un PDF ocupa al servidor.
        RateLimiter::for('pdf', fn (Request $r) => Limit::perMinute(30)->by('pdf:'.$r->user()->id));
    }
}
