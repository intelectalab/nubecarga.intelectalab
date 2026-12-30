<?php

use App\Modulos\Tarifario\Interfaz\TarifaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:api'])->group(function (): void {
    Route::middleware('permiso:VER_TARIFAS')->group(function (): void {
        Route::get('/tarifas', [TarifaController::class, 'listar']);
        Route::get('/tarifas/resumen', [TarifaController::class, 'resumen']);
        Route::get('/tarifas/opciones', [TarifaController::class, 'opciones']);
        Route::get('/tarifas/exportacion', [TarifaController::class, 'exportar']);
        Route::get('/tarifas/{id}', [TarifaController::class, 'ver'])->whereUuid('id');
    });
    Route::middleware('permiso:CAMBIAR_TARIFA')->group(function (): void {
        Route::post('/tarifas', [TarifaController::class, 'crear']);
        Route::post('/tarifas/revision', [TarifaController::class, 'revisar']);
        Route::post('/tarifas/{id}/cierre', [TarifaController::class, 'cerrar'])->whereUuid('id');
        Route::post('/tarifas/{id}/anulacion', [TarifaController::class, 'anular'])->whereUuid('id');
    });
});
