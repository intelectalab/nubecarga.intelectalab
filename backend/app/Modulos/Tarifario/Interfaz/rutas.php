<?php

use App\Modulos\Tarifario\Interfaz\CostoKmController;
use App\Modulos\Tarifario\Interfaz\RecargoController;
use App\Modulos\Tarifario\Interfaz\SimuladorController;
use App\Modulos\Tarifario\Interfaz\TarifaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:api'])->group(function (): void {
    Route::middleware('permiso:VER_TARIFAS')->group(function (): void {
        Route::get('/tarifas', [TarifaController::class, 'listar']);
        Route::get('/tarifas/resumen', [TarifaController::class, 'resumen']);
        Route::get('/tarifas/opciones', [TarifaController::class, 'opciones']);
        Route::get('/tarifas/exportacion', [TarifaController::class, 'exportar']);
        Route::get('/tarifas/{id}', [TarifaController::class, 'ver'])->whereUuid('id');
        Route::get('/recargos', [RecargoController::class, 'listar']);
        Route::get('/recargos/exportacion', [RecargoController::class, 'exportar']);
        Route::get('/recargos/{codigo}', [RecargoController::class, 'ver'])->where('codigo', '[A-Z_]{1,20}');
        Route::get('/simulaciones/recargos', [SimuladorController::class, 'recargos']);
        Route::post('/simulaciones', [SimuladorController::class, 'simular']);
    });
    Route::middleware('permiso:CAMBIAR_TARIFA')->group(function (): void {
        Route::post('/tarifas', [TarifaController::class, 'crear']);
        Route::post('/tarifas/revision', [TarifaController::class, 'revisar']);
        Route::post('/tarifas/{id}/cierre', [TarifaController::class, 'cerrar'])->whereUuid('id');
        Route::post('/tarifas/{id}/anulacion', [TarifaController::class, 'anular'])->whereUuid('id');
        Route::post('/recargos', [RecargoController::class, 'crear']);
        Route::post('/recargos/revision', [RecargoController::class, 'revisar']);
        Route::post('/recargos/{id}/cierre', [RecargoController::class, 'cerrar'])->whereUuid('id');
        Route::post('/recargos/{id}/anulacion', [RecargoController::class, 'anular'])->whereUuid('id');
    });
    // El costo deja ver el margen: lo mira quien puede ver márgenes y lo cambia quien además puede cambiar el costeo.
    Route::middleware('permiso:VER_MARGENES')->group(function (): void {
        Route::get('/costos-km', [CostoKmController::class, 'listar']);
        Route::get('/costos-km/exportacion', [CostoKmController::class, 'exportar']);
        Route::get('/costos-km/{codigo}', [CostoKmController::class, 'ver'])->where('codigo', '[A-Z0-9]{1,12}');
        Route::middleware('permiso:CAMBIAR_COSTEO')->group(function (): void {
            Route::post('/costos-km', [CostoKmController::class, 'crear']);
            Route::post('/costos-km/revision', [CostoKmController::class, 'revisar']);
            Route::post('/costos-km/{id}/cierre', [CostoKmController::class, 'cerrar'])->whereUuid('id');
            Route::post('/costos-km/{id}/anulacion', [CostoKmController::class, 'anular'])->whereUuid('id');
        });
    });
});
