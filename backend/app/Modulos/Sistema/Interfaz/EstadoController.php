<?php

namespace App\Modulos\Sistema\Interfaz;

use App\Modulos\Sistema\Aplicacion\RevisorDeServicios;
use Illuminate\Http\JsonResponse;

final class EstadoController
{
    public function __invoke(RevisorDeServicios $revisor): JsonResponse
    {
        $servicios = $revisor->revisar();

        return new JsonResponse([
            'data' => $servicios,
            'meta' => ['todo_responde' => ! in_array(false, $servicios, true)],
        ]);
    }
}
