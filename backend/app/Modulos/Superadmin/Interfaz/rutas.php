<?php

use App\Modulos\Superadmin\Aplicacion\DocumentosLegales;
use App\Modulos\Superadmin\Interfaz\AuditoriaController;
use App\Modulos\Superadmin\Interfaz\BlogController;
use App\Modulos\Superadmin\Interfaz\EmpresaController;
use App\Modulos\Superadmin\Interfaz\EquipoController;
use App\Modulos\Superadmin\Interfaz\InicioController;
use App\Modulos\Superadmin\Interfaz\PaginaController;
use App\Modulos\Superadmin\Interfaz\PlanDeEmpresaController;
use App\Modulos\Superadmin\Interfaz\ReclamacionesController;
use App\Modulos\Superadmin\Interfaz\SesionController;
use App\Modulos\Superadmin\Interfaz\SolicitudController;
use Illuminate\Support\Facades\Route;

Route::prefix('superadmin')->group(function (): void {
    Route::middleware('throttle:superadmin-ingreso')->group(function (): void {
        Route::post('/ingreso', [SesionController::class, 'comprobarClave']);
        Route::post('/ingreso/codigo', [SesionController::class, 'comprobarCodigo']);
        Route::post('/activacion/consulta', [SesionController::class, 'consultarActivacion']);
        Route::post('/activacion', [SesionController::class, 'activar']);
    });

    Route::middleware(['throttle:superadmin', 'superadmin'])->whereUuid(['id', 'usuario', 'contrato'])->group(function (): void {
        Route::get('/sesion', [SesionController::class, 'actual']);
        Route::delete('/sesion', [SesionController::class, 'salir']);

        Route::get('/inicio', InicioController::class);

        Route::middleware('superadmin.administra')->prefix('equipo')->group(function (): void {
            Route::get('/', [EquipoController::class, 'listar']);
            Route::get('/exportacion', [EquipoController::class, 'exportar']);
            Route::post('/', [EquipoController::class, 'invitar'])->middleware('throttle:superadmin-invitar');
            Route::post('/{id}/invitacion', [EquipoController::class, 'enviarInvitacion'])->middleware('throttle:superadmin-invitar');
            Route::put('/{id}/rol', [EquipoController::class, 'cambiarRol']);
            Route::delete('/{id}/sesiones', [EquipoController::class, 'cerrarSesiones']);
            Route::delete('/{id}', [EquipoController::class, 'retirar']);
        });

        Route::get('/plan-por-empresa', [PlanDeEmpresaController::class, 'listar']);
        Route::get('/plan-por-empresa/resumen', [PlanDeEmpresaController::class, 'resumen']);
        Route::get('/plan-por-empresa/exportacion', [PlanDeEmpresaController::class, 'exportar']);
        Route::post('/empresas/{id}/planes', [PlanDeEmpresaController::class, 'asignar']);
        Route::delete('/empresas/{id}/planes/{contrato}', [PlanDeEmpresaController::class, 'anular']);

        Route::get('/empresas', [EmpresaController::class, 'listar']);
        Route::get('/empresas/resumen', [EmpresaController::class, 'resumen']);
        Route::get('/empresas/exportacion', [EmpresaController::class, 'exportar']);
        Route::post('/empresas', [EmpresaController::class, 'crear']);
        Route::get('/empresas/{id}', [EmpresaController::class, 'ver']);
        Route::post('/empresas/{id}/suspension', [EmpresaController::class, 'suspender']);
        Route::delete('/empresas/{id}/suspension', [EmpresaController::class, 'reactivar']);
        Route::post('/empresas/{id}/invitaciones/{usuario}', [EmpresaController::class, 'reenviarInvitacion'])->middleware('throttle:superadmin-invitar');

        Route::get('/solicitudes', [SolicitudController::class, 'listar']);
        Route::get('/solicitudes/tablero', [SolicitudController::class, 'tablero']);
        Route::get('/solicitudes/exportacion', [SolicitudController::class, 'exportar']);
        Route::post('/solicitudes', [SolicitudController::class, 'registrar']);
        Route::get('/solicitudes/{id}', [SolicitudController::class, 'ver']);
        Route::put('/solicitudes/{id}/etapa', [SolicitudController::class, 'cambiarEtapa']);
        Route::post('/solicitudes/{id}/notas', [SolicitudController::class, 'anotar']);
        Route::post('/solicitudes/{id}/archivo', [SolicitudController::class, 'archivar']);
        Route::delete('/solicitudes/{id}/archivo', [SolicitudController::class, 'restaurar']);

        Route::get('/planes', [PaginaController::class, 'planes']);
        Route::put('/planes/{codigo}', [PaginaController::class, 'cambiarPlan'])->whereIn('codigo', ['CUMPLIMIENTO', 'OPERACION', 'GESTION']);
        Route::get('/legales', [PaginaController::class, 'legales']);
        Route::post('/legales/{tipo}/borrador', [PaginaController::class, 'crearBorrador'])->whereIn('tipo', array_keys(DocumentosLegales::NOMBRES));
        Route::get('/legales/{id}', [PaginaController::class, 'verLegal']);
        Route::put('/legales/{id}', [PaginaController::class, 'guardarLegal']);
        Route::delete('/legales/{id}', [PaginaController::class, 'descartarLegal']);
        Route::post('/legales/{id}/publicacion', [PaginaController::class, 'publicarLegal']);
        Route::get('/negocio', [PaginaController::class, 'negocio']);
        Route::put('/negocio', [PaginaController::class, 'cambiarNegocio']);

        Route::get('/blog', [BlogController::class, 'listar']);
        Route::get('/blog/exportacion', [BlogController::class, 'exportar']);
        Route::post('/blog', [BlogController::class, 'crear']);
        Route::get('/blog/{id}', [BlogController::class, 'ver']);
        Route::put('/blog/{id}', [BlogController::class, 'guardar']);
        Route::post('/blog/{id}/publicacion', [BlogController::class, 'publicar']);
        Route::delete('/blog/{id}/publicacion', [BlogController::class, 'retirar']);
        Route::post('/blog/{id}/archivo', [BlogController::class, 'archivar']);
        Route::delete('/blog/{id}/archivo', [BlogController::class, 'restaurar']);
        Route::get('/blog/{id}/imagen', [BlogController::class, 'verImagen']);
        Route::post('/blog/{id}/imagen', [BlogController::class, 'ponerImagen']);
        Route::delete('/blog/{id}/imagen', [BlogController::class, 'quitarImagen']);

        Route::get('/reclamaciones', [ReclamacionesController::class, 'listar']);
        Route::get('/reclamaciones/resumen', [ReclamacionesController::class, 'resumen']);
        Route::get('/reclamaciones/exportacion', [ReclamacionesController::class, 'exportar']);
        Route::get('/reclamaciones/{id}', [ReclamacionesController::class, 'ver']);
        Route::post('/reclamaciones/{id}/respuesta', [ReclamacionesController::class, 'contestar']);
        Route::post('/reclamaciones/{id}/envio', [ReclamacionesController::class, 'reenviar'])->middleware('throttle:superadmin-invitar');

        Route::get('/auditoria', [AuditoriaController::class, 'listar']);
        Route::get('/auditoria/exportacion', [AuditoriaController::class, 'exportar']);
    });
});
