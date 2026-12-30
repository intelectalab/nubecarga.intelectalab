<?php

namespace App\Modulos\Sitio\Interfaz;

use App\Modulos\Sitio\Aplicacion\RecibirSolicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SolicitudDemoController
{
    public function recibir(Request $request, RecibirSolicitud $recibir): JsonResponse
    {
        $datos = DatosDeSolicitud::recibir($request, 'Marque la casilla para que podamos contactarlo.');

        // Campo que las personas no ven y los robots llenan. Se responde igual, para que no aprendan a evitarlo.
        if (($request->validate(['sitio_web' => ['nullable', 'string']])['sitio_web'] ?? null) === null) {
            $recibir->ejecutar($datos, $request->ip());
        }

        return new JsonResponse(['data' => (object) [], 'meta' => (object) []], 201);
    }
}
