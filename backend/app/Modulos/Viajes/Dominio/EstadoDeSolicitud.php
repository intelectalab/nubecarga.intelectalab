<?php

namespace App\Modulos\Viajes\Dominio;

enum EstadoDeSolicitud: string
{
    case Pendiente = 'PENDIENTE';
    /** Ya tiene orden de viaje, aunque sea en borrador. */
    case Atendida = 'ATENDIDA';
    case Anulada = 'ANULADA';

    public function nombre(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::Atendida => 'Con orden',
            self::Anulada => 'Anulada',
        };
    }

    /** «SF-0042». */
    public static function numero(int $numero): string
    {
        return sprintf('SF-%04d', $numero);
    }
}
