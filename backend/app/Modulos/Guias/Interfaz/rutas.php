<?php

use App\Modulos\Guias\Interfaz\GuiaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:api'])->group(function (): void {
    // Muestra el documento del conductor: solo quien emite.
    Route::middleware('permiso:EMITIR_GRE')->group(function (): void {
        Route::get('/viajes/{id}/guia', [GuiaController::class, 'ver'])->whereUuid('id');
        Route::post('/viajes/{id}/guia', [GuiaController::class, 'emitir'])->whereUuid('id');
    });
    Route::post('/guias/{id}/anulacion', [GuiaController::class, 'anular'])->whereUuid('id')->middleware('permiso:ANULAR_GRE');
});
