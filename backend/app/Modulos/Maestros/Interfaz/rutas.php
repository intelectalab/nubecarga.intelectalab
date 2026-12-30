<?php

use App\Modulos\Maestros\Interfaz\ClienteController;
use App\Modulos\Maestros\Interfaz\ConductorController;
use App\Modulos\Maestros\Interfaz\RutaController;
use App\Modulos\Maestros\Interfaz\TramoOficialController;
use App\Modulos\Maestros\Interfaz\UbigeoController;
use App\Modulos\Maestros\Interfaz\UnidadController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:api'])->group(function (): void {
    // Lista pública del INEI: la necesita cualquiera que escriba una dirección.
    Route::get('/ubigeos', [UbigeoController::class, 'listar']);

    Route::middleware('permiso:GESTIONAR_CLIENTES')->group(function (): void {
        Route::get('/clientes', [ClienteController::class, 'listar']);
        Route::get('/clientes/resumen', [ClienteController::class, 'resumen']);
        Route::get('/clientes/exportacion', [ClienteController::class, 'exportar']);
        Route::post('/clientes', [ClienteController::class, 'crear']);

        Route::whereUuid('id')->group(function (): void {
            Route::get('/clientes/{id}', [ClienteController::class, 'ver']);
            Route::put('/clientes/{id}', [ClienteController::class, 'editar']);
            Route::post('/clientes/{id}/desactivacion', [ClienteController::class, 'desactivar']);
            Route::delete('/clientes/{id}/desactivacion', [ClienteController::class, 'activar']);
        });
    });

    Route::middleware('permiso:GESTIONAR_CONDUCTORES')->group(function (): void {
        Route::get('/conductores', [ConductorController::class, 'listar']);
        Route::get('/conductores/resumen', [ConductorController::class, 'resumen']);
        Route::get('/conductores/activos', [ConductorController::class, 'activos']);
        Route::get('/conductores/exportacion', [ConductorController::class, 'exportar']);
        Route::post('/conductores', [ConductorController::class, 'crear']);

        Route::whereUuid('id')->group(function (): void {
            Route::get('/conductores/{id}', [ConductorController::class, 'ver']);
            Route::put('/conductores/{id}', [ConductorController::class, 'editar']);
            Route::post('/conductores/{id}/desactivacion', [ConductorController::class, 'desactivar']);
            Route::delete('/conductores/{id}/desactivacion', [ConductorController::class, 'activar']);
        });
    });

    Route::middleware('permiso:VER_RUTAS')->group(function (): void {
        Route::get('/rutas', [RutaController::class, 'listar']);
        Route::get('/rutas/resumen', [RutaController::class, 'resumen']);
        Route::get('/rutas/exportacion', [RutaController::class, 'exportar']);
        Route::get('/rutas/{id}', [RutaController::class, 'ver'])->whereUuid('id');

        Route::middleware('permiso:GESTIONAR_RUTAS')->group(function (): void {
            Route::get('/tramos-oficiales', [TramoOficialController::class, 'listar']);
            Route::post('/rutas', [RutaController::class, 'crear']);
            Route::whereUuid('id')->group(function (): void {
                Route::put('/rutas/{id}', [RutaController::class, 'editar']);
                Route::post('/rutas/{id}/desactivacion', [RutaController::class, 'desactivar']);
                Route::delete('/rutas/{id}/desactivacion', [RutaController::class, 'activar']);
            });
        });
    });

    Route::middleware('permiso:VER_UNIDADES')->group(function (): void {
        Route::get('/unidades', [UnidadController::class, 'listar']);
        Route::get('/unidades/resumen', [UnidadController::class, 'resumen']);
        Route::get('/unidades/catalogos', [UnidadController::class, 'catalogos']);
        Route::get('/unidades/exportacion', [UnidadController::class, 'exportar']);
        Route::get('/unidades/{id}', [UnidadController::class, 'ver'])->whereUuid('id');

        Route::middleware('permiso:GESTIONAR_UNIDADES')->group(function (): void {
            Route::post('/unidades', [UnidadController::class, 'crear']);
            Route::whereUuid('id')->group(function (): void {
                Route::put('/unidades/{id}', [UnidadController::class, 'editar']);
                Route::post('/unidades/{id}/desactivacion', [UnidadController::class, 'desactivar']);
                Route::delete('/unidades/{id}/desactivacion', [UnidadController::class, 'activar']);
            });
        });
    });
});
