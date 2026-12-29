<?php

namespace App\Modulos\Acceso\Infraestructura;

use App\Modulos\Acceso\Aplicacion\Sesiones;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Acceso\Interfaz\CrearEmpresaCommand;
use App\Modulos\Acceso\Interfaz\SesionController;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AccesoServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Correos', 'acceso');
        $this->commands([CrearEmpresaCommand::class]);

        Auth::viaRequest('sesion-nubecarga', function (Request $request): ?Usuario {
            $acceso = $request->cookie(SesionController::ACCESO);
            $sesion = is_string($acceso) ? $this->app->make(Sesiones::class)->reconocer($acceso) : null;
            $request->attributes->set('sesion', $sesion);

            return $sesion?->usuario;
        });

        RateLimiter::for('acceso', fn (Request $r) => Limit::perMinute(60)->by('ip:'.$r->ip()));
        RateLimiter::for('recuperar', fn (Request $r) => Limit::perHour(20)->by('ip:'.$r->ip()));
        RateLimiter::for('api', fn (Request $r) => [
            Limit::perMinute(300)->by('usuario:'.$r->user()->id),
            Limit::perMinute(3000)->by('tenant:'.$r->user()->tenant_id),
        ]);
    }
}
