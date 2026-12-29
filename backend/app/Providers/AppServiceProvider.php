<?php

namespace App\Providers;

use App\Modulos\Sistema\Aplicacion\RevisorDeServicios;
use App\Modulos\Sistema\Infraestructura\RevisorDeServiciosReal;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RevisorDeServicios::class, RevisorDeServiciosReal::class);
    }
}
