<?php

namespace App\Modulos\Guias\Dominio;

/** Lo que pasa en camino y obliga a complementar la guía (R.S. 255-2015, art. 7, modificado por la R.S. 108-2026). */
enum TipoDeEvento: string
{
    case CambioDeConductor = 'CAMBIO_CONDUCTOR';
    case CambioDeUnidad = 'CAMBIO_UNIDAD';
    case CambioDeLlegada = 'CAMBIO_LLEGADA';

    public function nombre(): string
    {
        return match ($this) {
            self::CambioDeConductor => 'Cambio de conductor',
            self::CambioDeUnidad => 'Cambio de unidad',
            self::CambioDeLlegada => 'Cambio de punto de llegada',
        };
    }
}
