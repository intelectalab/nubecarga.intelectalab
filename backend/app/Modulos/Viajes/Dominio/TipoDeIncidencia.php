<?php

namespace App\Modulos\Viajes\Dominio;

enum TipoDeIncidencia: string
{
    case Demora = 'DEMORA';
    case Averia = 'AVERIA';
    case Accidente = 'ACCIDENTE';
    case RechazoDeCarga = 'RECHAZO_CARGA';
    case Robo = 'ROBO';
    case BloqueoDeVia = 'BLOQUEO_VIA';
    /** Se registra solo al cambiar de conductor. */
    case CambioDeConductor = 'CAMBIO_CONDUCTOR';

    public function nombre(): string
    {
        return match ($this) {
            self::Demora => 'Demora',
            self::Averia => 'Avería',
            self::Accidente => 'Accidente',
            self::RechazoDeCarga => 'Rechazo de carga',
            self::Robo => 'Robo',
            self::BloqueoDeVia => 'Bloqueo de vía',
            self::CambioDeConductor => 'Cambio de conductor',
        };
    }

    /** No se cierra sin al menos una foto (doc 31). */
    public function exigeFoto(): bool
    {
        return $this === self::Accidente || $this === self::Robo;
    }

    /** «INC-0042». */
    public static function numero(int $numero): string
    {
        return sprintf('INC-%04d', $numero);
    }
}
