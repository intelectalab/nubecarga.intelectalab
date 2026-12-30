<?php

namespace App\Modulos\Acceso\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Modulos\Acceso\Aplicacion\Permisos;
use App\Modulos\Acceso\Dominio\Permiso;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Uso en rutas: ->middleware('permiso:GESTIONAR_USUARIOS'); con varios separados por coma basta uno. El intento sin permiso queda en la auditoría. */
final class ExigirPermiso
{
    public function __construct(private readonly Permisos $permisos, private readonly Auditoria $auditoria) {}

    public function handle(Request $request, Closure $next, string ...$permisos): Response
    {
        $this->comprobar($request, ...$permisos);

        return $next($request);
    }

    /** Para cuando el permiso depende del registro y no de la ruta. */
    public function comprobar(Request $request, string ...$permisos): void
    {
        $usuario = $request->user();
        if (! array_any($permisos, fn (string $p) => $this->permisos->tiene($usuario, Permiso::from($p)))) {
            $this->auditoria->registrar('INTENTO_SIN_PERMISO', 'permiso', null, $usuario->id, despues: ['permiso' => $permisos[0], 'accion' => $request->method().' '.$request->path()], request: $request);
            abort(403);
        }
    }
}
