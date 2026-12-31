<?php

use App\Modulos\Viajes\Interfaz\SolicitudController;
use App\Modulos\Viajes\Interfaz\ViajeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:api'])->group(function (): void {
    Route::middleware('permiso:VER_VIAJES')->group(function (): void {
        Route::get('/viajes', [ViajeController::class, 'listar']);
        Route::get('/viajes/resumen', [ViajeController::class, 'resumen']);
        Route::get('/viajes/exportacion', [ViajeController::class, 'exportar']);
        Route::get('/viajes/{id}', [ViajeController::class, 'ver'])->whereUuid('id');
        Route::get('/solicitudes-flete', [SolicitudController::class, 'listar']);
        Route::get('/solicitudes-flete/resumen', [SolicitudController::class, 'resumen']);
        Route::get('/solicitudes-flete/exportacion', [SolicitudController::class, 'exportar']);
        Route::get('/solicitudes-flete/{id}', [SolicitudController::class, 'ver'])->whereUuid('id');
    });
    Route::middleware('permiso:PROGRAMAR_VIAJES')->group(function (): void {
        Route::get('/viajes/opciones', [ViajeController::class, 'opciones']);
        Route::post('/viajes', [ViajeController::class, 'crear']);
        Route::post('/viajes/revision', [ViajeController::class, 'revisar']);
        Route::post('/solicitudes-flete', [SolicitudController::class, 'crear']);
        Route::post('/solicitudes-flete/desde-cotizacion', [SolicitudController::class, 'desdeCotizacion']);
        Route::whereUuid('id')->group(function (): void {
            Route::put('/viajes/{id}', [ViajeController::class, 'editar']);
            Route::delete('/viajes/{id}', [ViajeController::class, 'descartar']);
            Route::put('/solicitudes-flete/{id}', [SolicitudController::class, 'editar']);
            Route::post('/solicitudes-flete/{id}/anulacion', [SolicitudController::class, 'anular']);
        });
    });
});
