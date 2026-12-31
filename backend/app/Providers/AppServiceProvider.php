<?php

namespace App\Providers;

use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Guias\Aplicacion\EmisorDeGuias;
use App\Modulos\Guias\Infraestructura\EmisorSimulado;
use App\Modulos\Guias\Infraestructura\SinEmisor;
use App\Modulos\Sistema\Aplicacion\RevisorDeServicios;
use App\Modulos\Sistema\Infraestructura\RevisorDeServiciosReal;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ContextoTenant::class);
        $this->app->bind(RevisorDeServicios::class, RevisorDeServiciosReal::class);
        // El simulado nunca en producción: ahí una guía sin validez detiene un camión.
        $this->app->bind(EmisorDeGuias::class, fn ($app) => $app->make(config('guias.emisor') === 'simulado' && ! $app->isProduction() ? EmisorSimulado::class : SinEmisor::class));
    }

    public function boot(): void
    {
        // Al deshacer una transacción, PostgreSQL también deshace la empresa fijada dentro de ella.
        Event::listen([ConnectionEstablished::class, TransactionRolledBack::class], function (ConnectionEstablished|TransactionRolledBack $evento): void {
            if ($evento->connection->getName() === config('database.default')) {
                $this->app->make(ContextoTenant::class)->aplicarA($evento->connection);
            }
        });

        // Un proceso de cola atiende a muchas empresas: ninguna tarea hereda la de la anterior.
        // Con «sync» la tarea corre dentro de la petición y limpiarla le quitaría su empresa.
        Queue::before(function (JobProcessing $evento): void {
            if ($evento->connectionName !== 'sync') {
                $this->app->make(ContextoTenant::class)->limpiar();
            }
        });
    }
}
