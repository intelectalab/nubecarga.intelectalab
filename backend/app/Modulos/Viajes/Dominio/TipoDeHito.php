<?php

namespace App\Modulos\Viajes\Dominio;

/** Los pasos de un viaje, en el orden en que ocurren (docs 05 y 07). El regreso solo existe si vuelve vacío. */
enum TipoDeHito: string
{
    case Salida = 'SALIDA';
    case LlegadaACarga = 'LLEGADA_CARGA';
    case Cargado = 'CARGADO';
    case LlegadaADescarga = 'LLEGADA_DESCARGA';
    case Descargado = 'DESCARGADO';
    case Regreso = 'REGRESO';

    public function nombre(): string
    {
        return match ($this) {
            self::Salida => 'Salida',
            self::LlegadaACarga => 'Llegada a la carga',
            self::Cargado => 'Cargado',
            self::LlegadaADescarga => 'Llegada a la descarga',
            self::Descargado => 'Descargado',
            self::Regreso => 'Regreso a la base',
        };
    }

    public function lugar(): int
    {
        return (int) array_search($this, self::cases(), true);
    }

    /** @return list<self> */
    public static function delViaje(bool $vuelveVacio): array
    {
        return $vuelveVacio ? self::cases() : array_slice(self::cases(), 0, -1);
    }

    /** Donde empieza o termina un tramo se anota el odómetro. */
    public function llevaOdometro(): bool
    {
        return in_array($this, [self::Salida, self::Descargado, self::Regreso], true);
    }
}
