<?php

namespace App\Modulos\Sistema\Aplicacion;

interface RevisorDeServicios
{
    /** @return array<string, bool> nombre del servicio => responde */
    public function revisar(): array;
}
