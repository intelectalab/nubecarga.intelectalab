<?php

namespace App\Modulos\Viajes\Dominio;

/** La máquina de estados del doc 05. «Cerrado» llega con la liquidación. */
enum EstadoDeViaje: string
{
    case Borrador = 'BORRADOR';
    case Programado = 'PROGRAMADO';
    case EnRuta = 'EN_RUTA';
    case Incidencia = 'INCIDENCIA';
    case Descargado = 'DESCARGADO';
    case Cerrado = 'CERRADO';
    case Anulado = 'ANULADO';

    public function nombre(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Programado => 'Programado',
            self::EnRuta => 'En ruta',
            self::Incidencia => 'Con incidencia',
            self::Descargado => 'Descargado',
            self::Cerrado => 'Cerrado',
            self::Anulado => 'Anulado',
        };
    }

    /** Antes de salir todavía se corrige. */
    public function seEdita(): bool
    {
        return $this === self::Borrador || $this === self::Programado;
    }

    /** Salió y todavía no descarga, avance o esté detenido. */
    public function vaEnCamino(): bool
    {
        return $this === self::EnRuta || $this === self::Incidencia;
    }
}
