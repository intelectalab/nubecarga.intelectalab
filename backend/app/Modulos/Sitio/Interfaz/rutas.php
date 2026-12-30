<?php

use App\Modulos\Sitio\Aplicacion\ContenidoPublico;
use App\Modulos\Sitio\Interfaz\ContenidoController;
use App\Modulos\Sitio\Interfaz\ReclamacionController;
use App\Modulos\Sitio\Interfaz\SolicitudDemoController;
use Illuminate\Support\Facades\Route;

Route::post('/solicitudes-demo', [SolicitudDemoController::class, 'recibir'])->middleware('throttle:solicitar-demo');
Route::post('/reclamaciones', [ReclamacionController::class, 'registrar'])->middleware('throttle:reclamar');

Route::middleware('throttle:sitio')->group(function (): void {
    Route::get('/sitio', [ContenidoController::class, 'ver']);
    Route::get('/sitio/legales/{pagina}', [ContenidoController::class, 'legal'])->whereIn('pagina', array_keys(ContenidoPublico::LEGALES));
    Route::get('/sitio/blog', [ContenidoController::class, 'blog']);
    Route::get('/sitio/blog/{slug}', [ContenidoController::class, 'articulo'])->where('slug', '[a-z0-9-]{1,160}');
    Route::get('/sitio/blog/imagenes/{nombre}', [ContenidoController::class, 'imagen'])->where('nombre', '[0-9a-z]{26}\.jpg');
});
