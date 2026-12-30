<?php

use App\Modulos\Documentos\Interfaz\DocumentoController;
use App\Modulos\Documentos\Interfaz\VencimientoController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:api'])->group(function (): void {
    // Cada persona ve en la matriz solo lo que su permiso le deja ver.
    Route::middleware('permiso:VER_UNIDADES,GESTIONAR_CONDUCTORES')->group(function (): void {
        Route::get('/vencimientos', [VencimientoController::class, 'listar']);
        Route::get('/vencimientos/resumen', [VencimientoController::class, 'resumen']);
        Route::get('/vencimientos/exportacion', [VencimientoController::class, 'exportar']);
    });

    Route::post('/conductores/sctr', [DocumentoController::class, 'subirSctr'])->middleware('permiso:GESTIONAR_CONDUCTORES');

    Route::whereUuid('id')->group(function (): void {
        // Quien ve una unidad ve sus documentos; quien la gestiona, los sube.
        Route::get('/unidades/{id}/documentos', [DocumentoController::class, 'deUnidad'])->middleware('permiso:VER_UNIDADES');
        Route::post('/unidades/{id}/documentos', [DocumentoController::class, 'subirAUnidad'])->middleware('permiso:GESTIONAR_UNIDADES');
        Route::middleware('permiso:GESTIONAR_CONDUCTORES')->group(function (): void {
            Route::get('/conductores/{id}/documentos', [DocumentoController::class, 'deConductor']);
            Route::post('/conductores/{id}/documentos', [DocumentoController::class, 'subirAConductor']);
        });

        // El permiso depende de quién es el documento: lo comprueba el controlador antes que nada.
        Route::get('/documentos/{id}/enlace', [DocumentoController::class, 'enlace']);
        Route::put('/documentos/{id}', [DocumentoController::class, 'corregir']);
        Route::delete('/documentos/{id}', [DocumentoController::class, 'retirar']);
    });
});
