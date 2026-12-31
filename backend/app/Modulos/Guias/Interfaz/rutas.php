<?php

use App\Modulos\Guias\Interfaz\CasosEspecialesController;
use App\Modulos\Guias\Interfaz\GuiaController;
use App\Modulos\Guias\Interfaz\ListaDeGuiasController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:api'])->group(function (): void {
    // Muestra el documento del conductor: solo quien emite.
    Route::middleware('permiso:EMITIR_GRE')->group(function (): void {
        Route::get('/viajes/{id}/guia', [GuiaController::class, 'ver'])->whereUuid('id');
        Route::post('/viajes/{id}/guia', [GuiaController::class, 'emitir'])->whereUuid('id');
        Route::get('/guias', [ListaDeGuiasController::class, 'listar']);
        Route::get('/guias/resumen', [ListaDeGuiasController::class, 'resumen']);
        Route::get('/guias/exportacion', [ListaDeGuiasController::class, 'exportar']);
        Route::get('/guias/archivos', [ListaDeGuiasController::class, 'descargarVarias'])->middleware('throttle:pdf');
        Route::get('/guias/{id}/archivos/{archivo}', [ListaDeGuiasController::class, 'descargar'])->whereUuid('id')->whereIn('archivo', ['pdf', 'xml', 'cdr'])->middleware('throttle:pdf');
        Route::post('/guias/{id}/reintento', [ListaDeGuiasController::class, 'reintentar'])->whereUuid('id')->middleware('throttle:reintentar-guia');
        Route::put('/guias/registro-mtc', [CasosEspecialesController::class, 'guardarRegistroMtc']);
        Route::get('/guias/unidades', [CasosEspecialesController::class, 'unidades']);
        Route::post('/viajes/{id}/guias-por-evento', [CasosEspecialesController::class, 'registrarCambio'])->whereUuid('id');
        Route::put('/guias/{id}/numero', [CasosEspecialesController::class, 'anotarNumero'])->whereUuid('id');
        Route::post('/guias/{id}/no-corresponde', [CasosEspecialesController::class, 'noCorresponde'])->whereUuid('id');
    });
    Route::put('/viajes/{id}/documentos-relacionados', [CasosEspecialesController::class, 'guardarDocumentos'])->whereUuid('id')->middleware('permiso:EMITIR_GRE,PROGRAMAR_VIAJES');
    Route::post('/guias/{id}/anulacion', [GuiaController::class, 'anular'])->whereUuid('id')->middleware('permiso:ANULAR_GRE');
});
