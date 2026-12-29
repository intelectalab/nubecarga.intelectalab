<?php

use App\Modulos\Acceso\Interfaz\EnlaceController;
use App\Modulos\Acceso\Interfaz\SesionController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:acceso')->group(function (): void {
    Route::post('/sesiones', [SesionController::class, 'ingresar']);
    Route::post('/sesiones/renovacion', [SesionController::class, 'renovar']);
    Route::post('/recuperaciones', [EnlaceController::class, 'recuperar'])->middleware('throttle:recuperar');
    Route::post('/enlaces-acceso/consulta', [EnlaceController::class, 'consultar']);
    Route::post('/enlaces-acceso/clave', [EnlaceController::class, 'crearClave']);
});

Route::middleware(['auth', 'throttle:api'])->group(function (): void {
    Route::get('/sesiones/actual', [SesionController::class, 'actual']);
    Route::delete('/sesiones/actual', [SesionController::class, 'salir']);
});
