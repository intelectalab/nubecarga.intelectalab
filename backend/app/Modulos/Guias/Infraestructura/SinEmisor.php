<?php

namespace App\Modulos\Guias\Infraestructura;

use App\Modulos\Guias\Aplicacion\EmisorDeGuias;
use App\Modulos\Guias\Aplicacion\EmisorNoResponde;
use App\Modulos\Guias\Aplicacion\Respuesta;
use App\Modulos\Guias\Infraestructura\Modelos\Guia;

/** Mientras no esté conectado GestorPro360. */
final class SinEmisor implements EmisorDeGuias
{
    public function disponible(): bool
    {
        return false;
    }

    public function esDePrueba(): bool
    {
        return false;
    }

    public function emitir(Guia $guia): Respuesta
    {
        throw new EmisorNoResponde('No hay emisor de guías conectado.');
    }

    public function consultar(Guia $guia): Respuesta
    {
        return $this->emitir($guia);
    }

    public function archivos(Guia $guia): array
    {
        throw new EmisorNoResponde('No hay emisor de guías conectado.');
    }
}
