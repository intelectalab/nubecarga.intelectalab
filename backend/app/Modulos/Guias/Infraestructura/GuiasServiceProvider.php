<?php

namespace App\Modulos\Guias\Infraestructura;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class GuiasServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Pdf', 'guias-pdf');
        // Si el servicio está caído, insistir no ayuda.
        RateLimiter::for('reintentar-guia', fn (Request $r) => Limit::perMinute(10)->by('reintentar-guia:'.$r->user()->id));
    }
}
