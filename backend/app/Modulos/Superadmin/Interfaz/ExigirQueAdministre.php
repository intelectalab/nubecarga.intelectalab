<?php

namespace App\Modulos\Superadmin\Interfaz;

use App\Modulos\Superadmin\Aplicacion\Bitacora;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Dominio\RolDelEquipo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Solo quien administra al equipo de NubeCarga. Va después de «superadmin». */
final class ExigirQueAdministre
{
    public function __construct(private readonly Bitacora $bitacora) {}

    public function handle(Request $request, Closure $next): Response
    {
        $yo = $request->attributes->get('superadmin');
        if ($yo->rol !== RolDelEquipo::Administrador) {
            $this->bitacora->registrar($request, Accion::SinPermiso, $yo->id, sobre: 'Usuarios del equipo');
            abort(403);
        }

        return $next($request);
    }
}
