<?php

namespace App\Modulos\Maestros\Interfaz;

use App\Modulos\Maestros\Infraestructura\Modelos\Ubigeo;
use Illuminate\Http\JsonResponse;

final class UbigeoController
{
    /** Todos los distritos vigentes. Son pocos y casi no cambian: la pantalla los pide una vez. */
    public function listar(): JsonResponse
    {
        return new JsonResponse([
            'data' => Ubigeo::query()->toBase()->whereNull('vigente_hasta')->orderBy('codigo')->get(['codigo', 'departamento', 'provincia', 'distrito']),
            'meta' => (object) [],
        ]);
    }
}
