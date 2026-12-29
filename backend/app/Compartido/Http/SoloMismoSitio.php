<?php

namespace App\Compartido\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Otra página no puede hacer cambios usando la sesión abierta de la persona (CSRF). Acompaña a las cookies SameSite. */
final class SoloMismoSitio
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe()) {
            $origen = $request->headers->get('Sec-Fetch-Site');
            $ajeno = $origen !== null && $origen !== 'same-origin';
            // Un formulario de otra página no puede enviar JSON.
            $formulario = $request->getContent() !== '' && ! $request->isJson();
            abort_if($ajeno || $formulario, 403);
        }

        return $next($request);
    }
}
