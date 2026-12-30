<?php

namespace App\Modulos\Maestros\Interfaz;

use App\Modulos\Maestros\Infraestructura\TramosOficiales;
use Illuminate\Http\JsonResponse;

final class TramoOficialController
{
    /** La tabla vigente completa: son menos de 200 tramos y cambia una vez al año. */
    public function listar(TramosOficiales $tramos): JsonResponse
    {
        return new JsonResponse(['data' => $tramos->vigentes(), 'meta' => (object) []]);
    }
}
