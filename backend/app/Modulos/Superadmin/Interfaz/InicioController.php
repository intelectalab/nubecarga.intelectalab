<?php

namespace App\Modulos\Superadmin\Interfaz;

use App\Modulos\Superadmin\Aplicacion\Pendientes;
use Illuminate\Http\JsonResponse;

final class InicioController
{
    public function __invoke(Pendientes $pendientes): JsonResponse
    {
        return new JsonResponse(['data' => $pendientes->deHoy(), 'meta' => (object) []]);
    }
}
