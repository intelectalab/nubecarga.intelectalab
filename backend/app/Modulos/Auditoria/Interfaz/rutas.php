<?php

use App\Modulos\Auditoria\Interfaz\AuditoriaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:api', 'administrador'])->group(function (): void {
    Route::get('/auditoria', [AuditoriaController::class, 'listar']);
    Route::get('/auditoria/resumen', [AuditoriaController::class, 'resumen']);
    Route::get('/auditoria/exportacion', [AuditoriaController::class, 'exportar']);
});
