<?php

use App\Modulos\Viajes\Dominio\TipoDeHito;
use App\Modulos\Viajes\Interfaz\IncidenciaController;
use App\Modulos\Viajes\Interfaz\ProgramacionController;
use App\Modulos\Viajes\Interfaz\SeguimientoController;
use App\Modulos\Viajes\Interfaz\SolicitudController;
use App\Modulos\Viajes\Interfaz\TerceroController;
use App\Modulos\Viajes\Interfaz\ViajeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:api'])->group(function (): void {
    Route::middleware('permiso:VER_VIAJES')->group(function (): void {
        Route::get('/viajes', [ViajeController::class, 'listar']);
        Route::get('/viajes/resumen', [ViajeController::class, 'resumen']);
        Route::get('/viajes/exportacion', [ViajeController::class, 'exportar']);
        Route::get('/viajes/{id}', [ViajeController::class, 'ver'])->whereUuid('id');
        Route::get('/viajes/{id}/seguimiento', [SeguimientoController::class, 'ver'])->whereUuid('id');
        Route::get('/incidencias/{id}/evidencias/{evidencia}/enlace', [IncidenciaController::class, 'enlace'])->whereUuid(['id', 'evidencia']);
        Route::get('/terceros', [TerceroController::class, 'listar']);
        Route::get('/terceros/exportacion', [TerceroController::class, 'exportar']);
        Route::get('/solicitudes-flete', [SolicitudController::class, 'listar']);
        Route::get('/solicitudes-flete/resumen', [SolicitudController::class, 'resumen']);
        Route::get('/solicitudes-flete/exportacion', [SolicitudController::class, 'exportar']);
        Route::get('/solicitudes-flete/{id}', [SolicitudController::class, 'ver'])->whereUuid('id');
    });
    Route::middleware('permiso:PROGRAMAR_VIAJES')->group(function (): void {
        Route::get('/programacion', [ProgramacionController::class, 'semana']);
        Route::post('/terceros', [TerceroController::class, 'crear']);
        Route::get('/viajes/opciones', [ViajeController::class, 'opciones']);
        Route::post('/viajes', [ViajeController::class, 'crear']);
        Route::post('/viajes/revision', [ViajeController::class, 'revisar']);
        Route::post('/solicitudes-flete', [SolicitudController::class, 'crear']);
        Route::post('/solicitudes-flete/desde-cotizacion', [SolicitudController::class, 'desdeCotizacion']);
        Route::whereUuid('id')->group(function (): void {
            Route::put('/terceros/{id}', [TerceroController::class, 'editar']);
            Route::delete('/terceros/{id}/desactivacion', [TerceroController::class, 'activar']);
            Route::post('/terceros/{id}/desactivacion', [TerceroController::class, 'desactivar']);
            Route::put('/viajes/{id}/tercero', [TerceroController::class, 'anotarEnViaje']);
            Route::post('/viajes/{id}/programacion/revision', [ProgramacionController::class, 'revisar']);
            Route::put('/viajes/{id}/programacion', [ProgramacionController::class, 'mover']);
            Route::put('/viajes/{id}', [ViajeController::class, 'editar']);
            Route::delete('/viajes/{id}', [ViajeController::class, 'descartar']);
            Route::post('/viajes/{id}/anulacion', [SeguimientoController::class, 'anular']);
            Route::put('/viajes/{id}/pasos/{tipo}', [SeguimientoController::class, 'registrarPaso'])->whereIn('tipo', array_column(TipoDeHito::cases(), 'value'));
            Route::get('/viajes/{id}/relevos', [SeguimientoController::class, 'relevos']);
            Route::post('/viajes/{id}/cambio-de-conductor', [SeguimientoController::class, 'cambiarConductor']);
            Route::put('/viajes/{id}/termino', [SeguimientoController::class, 'cambiarTermino']);
            Route::post('/viajes/{id}/incidencias', [IncidenciaController::class, 'registrar']);
            Route::post('/incidencias/{id}/retorno', [IncidenciaController::class, 'retomar']);
            Route::post('/incidencias/{id}/cierre', [IncidenciaController::class, 'cerrar']);
            Route::post('/incidencias/{id}/anulacion', [IncidenciaController::class, 'anular']);
            Route::post('/incidencias/{id}/evidencias', [IncidenciaController::class, 'subirEvidencia']);
            Route::put('/solicitudes-flete/{id}', [SolicitudController::class, 'editar']);
            Route::post('/solicitudes-flete/{id}/anulacion', [SolicitudController::class, 'anular']);
        });
    });
});
