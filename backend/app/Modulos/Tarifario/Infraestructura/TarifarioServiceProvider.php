<?php

namespace App\Modulos\Tarifario\Infraestructura;

use Illuminate\Support\ServiceProvider;

final class TarifarioServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Correos', 'tarifario');
    }
}
