<?php

use App\Modulos\Acceso\Interfaz\EnlaceController;
use App\Modulos\Acceso\Interfaz\MiCuentaController;
use App\Modulos\Acceso\Interfaz\PermisoController;
use App\Modulos\Acceso\Interfaz\SesionController;
use App\Modulos\Acceso\Interfaz\SucursalController;
use App\Modulos\Acceso\Interfaz\UsuarioController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:acceso')->group(function (): void {
    Route::post('/sesiones', [SesionController::class, 'ingresar']);
    Route::post('/sesiones/segundo-factor', [SesionController::class, 'segundoFactor']);
    Route::post('/sesiones/renovacion', [SesionController::class, 'renovar']);
    Route::post('/recuperaciones', [EnlaceController::class, 'recuperar'])->middleware('throttle:recuperar');
    Route::post('/enlaces-acceso/consulta', [EnlaceController::class, 'consultar']);
    Route::post('/enlaces-acceso/clave', [EnlaceController::class, 'crearClave']);
});

Route::middleware(['auth', 'throttle:api'])->group(function (): void {
    Route::get('/sesiones/actual', [SesionController::class, 'actual']);
    Route::delete('/sesiones/actual', [SesionController::class, 'salir']);

    Route::get('/mi-cuenta/segundo-factor', [MiCuentaController::class, 'ver']);
    Route::post('/mi-cuenta/segundo-factor', [MiCuentaController::class, 'empezar']);
    Route::delete('/mi-cuenta/segundo-factor', [MiCuentaController::class, 'desactivar']);
    Route::post('/mi-cuenta/segundo-factor/confirmacion', [MiCuentaController::class, 'confirmar']);
    Route::post('/mi-cuenta/segundo-factor/respaldos', [MiCuentaController::class, 'renovarRespaldos']);

    Route::middleware('permiso:GESTIONAR_USUARIOS')->group(function (): void {
        Route::get('/usuarios', [UsuarioController::class, 'listar']);
        Route::get('/usuarios/resumen', [UsuarioController::class, 'resumen']);
        Route::get('/usuarios/opciones', [UsuarioController::class, 'opciones']);
        Route::get('/usuarios/exportacion', [UsuarioController::class, 'exportar']);
        Route::post('/usuarios', [UsuarioController::class, 'invitar'])->middleware('throttle:invitar');

        Route::whereUuid('id')->group(function (): void {
            Route::get('/usuarios/{id}', [UsuarioController::class, 'ver']);
            Route::put('/usuarios/{id}', [UsuarioController::class, 'editar']);
            Route::post('/usuarios/{id}/invitacion', [UsuarioController::class, 'reenviar'])->middleware('throttle:invitar');
            Route::post('/usuarios/{id}/suspension', [UsuarioController::class, 'suspender']);
            Route::delete('/usuarios/{id}/suspension', [UsuarioController::class, 'reactivar']);
            Route::delete('/usuarios/{id}/segundo-factor', [UsuarioController::class, 'quitarSegundoFactor']);
            Route::delete('/usuarios/{id}/sesiones', [UsuarioController::class, 'cerrarSesiones']);
        });

        Route::get('/permisos', [PermisoController::class, 'matriz']);
        Route::put('/permisos/{rol}/{permiso}', [PermisoController::class, 'configurar']);
    });

    Route::middleware('administrador')->group(function (): void {
        Route::get('/sucursales', [SucursalController::class, 'listar']);
        Route::get('/sucursales/exportacion', [SucursalController::class, 'exportar']);
        Route::post('/sucursales', [SucursalController::class, 'crear']);
        Route::put('/sucursales/{id}', [SucursalController::class, 'editar'])->whereUuid('id');
        Route::delete('/sucursales/{id}', [SucursalController::class, 'quitar'])->whereUuid('id');
    });
});
