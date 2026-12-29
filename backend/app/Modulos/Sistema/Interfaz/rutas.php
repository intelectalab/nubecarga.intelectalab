<?php

use App\Modulos\Sistema\Interfaz\EstadoController;
use Illuminate\Support\Facades\Route;

// Solo para desarrollo: en producción basta /up, que no revela qué servicios hay detrás.
if (! app()->isProduction()) {
    Route::get('/estado', EstadoController::class);
}
