<?php

namespace App\Modulos\Superadmin\Interfaz;

use App\Modulos\Superadmin\Aplicacion\Ingreso;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Deja pasar solo con la sesión del superadmin. La de una empresa no sirve aquí, ni esta en el panel de una empresa. */
final class ExigirSuperadmin
{
    public function __construct(private readonly Ingreso $ingreso) {}

    public function handle(Request $request, Closure $next): Response
    {
        $codigo = $request->cookie(SesionController::COOKIE);
        $sesion = is_string($codigo) ? $this->ingreso->reconocer($codigo) : null;
        if ($sesion === null) {
            throw new AuthenticationException;
        }
        $request->attributes->set('superadmin_sesion', $sesion);
        $request->attributes->set('superadmin', $sesion->usuario);

        $respuesta = $next($request);
        $respuesta->headers->set('Cache-Control', 'no-store, private');

        return $respuesta;
    }
}
