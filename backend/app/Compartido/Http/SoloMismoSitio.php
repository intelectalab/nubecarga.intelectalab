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
            // Un formulario de otra página no puede enviar JSON ni agregar una cabecera propia, que es lo que se pide al subir archivos.
            // Con archivos PHP deja vacío el contenido: por eso se mira también el tipo.
            $tipo = (string) $request->headers->get('Content-Type');
            $conArchivos = str_starts_with($tipo, 'multipart/form-data') && $request->headers->get('X-NubeCarga') === 'archivo';
            $formulario = ! $request->isJson() && ! $conArchivos && ($request->getContent() !== '' || $tipo !== '');
            abort_if($ajeno || $formulario, 403);
        }

        return $next($request);
    }
}
