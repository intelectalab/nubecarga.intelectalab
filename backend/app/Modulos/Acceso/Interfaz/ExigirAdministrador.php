<?php

namespace App\Modulos\Acceso\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Modulos\Acceso\Dominio\RolBase;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Para lo que la matriz de permisos no menciona y el doc 17 reserva al administrador. */
final class ExigirAdministrador
{
    public function __construct(private readonly Auditoria $auditoria) {}

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        if ($usuario->rol->codigo !== RolBase::Administrador->value) {
            $this->auditoria->registrar('INTENTO_SIN_PERMISO', 'permiso', null, $usuario->id, despues: ['permiso' => 'ADMINISTRADOR', 'accion' => $request->method().' '.$request->path()], request: $request);
            abort(403);
        }

        return $next($request);
    }
}
