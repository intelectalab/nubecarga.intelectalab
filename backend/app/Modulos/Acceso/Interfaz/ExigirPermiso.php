<?php

namespace App\Modulos\Acceso\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Modulos\Acceso\Aplicacion\Permisos;
use App\Modulos\Acceso\Dominio\Permiso;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Uso en rutas: ->middleware('permiso:GESTIONAR_USUARIOS'). El intento sin permiso queda en la auditoría. */
final class ExigirPermiso
{
    public function __construct(private readonly Permisos $permisos, private readonly Auditoria $auditoria) {}

    public function handle(Request $request, Closure $next, string $permiso): Response
    {
        $usuario = $request->user();
        if (! $this->permisos->tiene($usuario, Permiso::from($permiso))) {
            $this->auditoria->registrar('INTENTO_SIN_PERMISO', 'permiso', null, $usuario->id, despues: ['permiso' => $permiso, 'accion' => $request->method().' '.$request->path()], request: $request);
            abort(403);
        }

        return $next($request);
    }
}
